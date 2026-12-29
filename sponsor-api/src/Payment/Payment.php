<?php declare(strict_types = 1);

namespace App\Payment;

use App\Payment\Event\DisputeLost;
use App\Payment\Event\DisputeWon;
use App\Payment\Event\PaymentAbandoned;
use App\Payment\Event\PaymentConfirmationRequested;
use App\Payment\Event\PaymentDisputed;
use App\Payment\Event\PaymentFailed;
use App\Payment\Event\PaymentProcessing;
use App\Payment\Event\PaymentRefunded;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentReverted;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\Event\RefundFailed;
use App\Sponsor\SponsorId;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/**
 * One invoice in Stripe, or one proforma invoice in Fakturoid for a bank transfer. Everything here already happened there, so nothing is refused: a fact we know, or one that a
 * later fact replaced, is not recorded again.
 */
#[Aggregate('payment')]
final class Payment extends BasicAggregateRoot
{
    #[Id]
    private PaymentId $id;

    private PaymentStatus $status;

    private PaymentRequested $request;

    private ?PaymentSucceeded $success = null;

    private bool $confirmationRequested = false;

    private int $lastFailedAttempt = 0;

    /** @var array<string, bool> Stripe refund ID => whether it is still valid */
    private array $refunds = [];

    /** @var array<string, bool> Stripe dispute ID => whether it is still open */
    private array $disputes = [];

    /** @var array<string, MoneyReturned> by the ID of the refund or the dispute in Stripe */
    private array $returned = [];

    public static function request(
        PaymentId $id,
        SponsorId $sponsorId,
        SponsorshipId $sponsorshipId,
        PaymentPurpose $purpose,
        ?Tier $tier,
        int $netAmount,
        int $totalAmount,
        VatTreatment $vatTreatment,
        ?Period $period,
        ?string $dueOn = null,
    ): self
    {
        $self = new self();
        $self->recordThat(new PaymentRequested($id, $sponsorId, $sponsorshipId, $purpose, $tier, $netAmount, $totalAmount, $vatTreatment, $period, $dueOn));

        return $self;
    }

    public function details(): PaymentRequested
    {
        return $this->request;
    }

    public function isSucceeded(): bool
    {
        return $this->status === PaymentStatus::Succeeded;
    }

    public function receipt(): PaymentSucceeded
    {
        return $this->success ?? throw new PaymentNotSucceededYet();
    }

    /** @return bool whether we did not know about it yet */
    public function confirmationRequested(): bool
    {
        if (!$this->isOpen() || $this->confirmationRequested) {
            return false;
        }

        $this->recordThat(new PaymentConfirmationRequested());

        return true;
    }

    public function processing(): void
    {
        if ($this->isOpen() && $this->status !== PaymentStatus::Processing) {
            $this->recordThat(new PaymentProcessing());
        }
    }

    /** @return bool whether we did not know about it yet */
    public function succeeded(DateTimeImmutable $paidAt, PaymentMethodType $method, ?string $stripeChargeId): bool
    {
        if ($this->status === PaymentStatus::Succeeded) {
            return false;
        }

        $this->recordThat(new PaymentSucceeded($paidAt, $method, $stripeChargeId));

        return true;
    }

    /** The transfer that was matched to the proforma invoice belonged elsewhere. */
    public function notPaidAfterAll(): void
    {
        if ($this->status === PaymentStatus::Succeeded) {
            $this->recordThat(new PaymentReverted());
        }
    }

    /**
     * @param positive-int $attempt how many times Stripe has tried to collect the invoice, without the attempts that we asked for
     * @return bool whether we did not know about it yet
     */
    public function failed(int $attempt, string $reason, ?DateTimeImmutable $nextAttempt): bool
    {
        if (!$this->isOpen() || ($attempt <= $this->lastFailedAttempt && $this->status !== PaymentStatus::Processing)) {
            return false;
        }

        $this->recordThat(new PaymentFailed($attempt, $reason, $nextAttempt));

        return true;
    }

    /** @return bool whether we did not know about it yet */
    public function abandoned(): bool
    {
        if (!$this->isOpen()) {
            return false;
        }

        $this->recordThat(new PaymentAbandoned());

        return true;
    }

    public function refunded(string $stripeRefundId, int $amount, DateTimeImmutable $now): void
    {
        $this->assertSucceeded();
        if (!isset($this->refunds[$stripeRefundId])) {
            $this->recordThat(new PaymentRefunded($stripeRefundId, $amount, $now));
        }
    }

    /**
     * Stripe gave us the money back, and we have to return it in another way.
     *
     * @return bool whether we did not know about it yet
     */
    public function refundFailed(string $stripeRefundId): bool
    {
        if (($this->refunds[$stripeRefundId] ?? false) === false) {
            return false;
        }

        $this->recordThat(new RefundFailed($stripeRefundId));

        return true;
    }

    /** @return array<string, MoneyReturned> by the ID of the refund or the dispute in Stripe. Each needs a credit note. */
    public function returned(): array
    {
        return $this->returned;
    }

    public function disputed(string $stripeDisputeId, int $amount, string $reason): void
    {
        $this->assertSucceeded();
        if (!isset($this->disputes[$stripeDisputeId])) {
            $this->recordThat(new PaymentDisputed($stripeDisputeId, $amount, $reason));
        }
    }

    public function disputeWon(string $stripeDisputeId): void
    {
        if ($this->isDisputeOpen($stripeDisputeId)) {
            $this->recordThat(new DisputeWon($stripeDisputeId));
        }
    }

    public function disputeLost(string $stripeDisputeId, int $amount, DateTimeImmutable $now): void
    {
        if ($this->isDisputeOpen($stripeDisputeId)) {
            $this->recordThat(new DisputeLost($stripeDisputeId, $amount, $now));
        }
    }

    private function isOpen(): bool
    {
        return $this->status !== PaymentStatus::Succeeded && $this->status !== PaymentStatus::Abandoned;
    }

    private function isDisputeOpen(string $stripeDisputeId): bool
    {
        return $this->disputes[$stripeDisputeId] ?? throw new LogicException('Record the dispute before its result.');
    }

    private function assertSucceeded(): void
    {
        if ($this->status !== PaymentStatus::Succeeded) {
            throw new PaymentNotSucceededYet();
        }
    }

    #[Apply]
    protected function applyRequested(PaymentRequested $event): void
    {
        $this->id = $event->id;
        $this->status = PaymentStatus::Requested;
        $this->request = $event;
    }

    #[Apply(PaymentConfirmationRequested::class)]
    protected function applyConfirmationRequested(): void
    {
        $this->confirmationRequested = true;
    }

    #[Apply(PaymentProcessing::class)]
    protected function applyProcessing(): void
    {
        $this->status = PaymentStatus::Processing;
    }

    #[Apply]
    protected function applySucceeded(PaymentSucceeded $event): void
    {
        $this->success = $event;
        $this->status = PaymentStatus::Succeeded;
    }

    #[Apply(PaymentReverted::class)]
    protected function applyReverted(): void
    {
        $this->success = null;
        $this->status = PaymentStatus::Requested;
    }

    /** The next attempt may need a confirmation again. */
    #[Apply]
    protected function applyFailed(PaymentFailed $event): void
    {
        $this->status = PaymentStatus::Failed;
        $this->lastFailedAttempt = $event->attempt;
        $this->confirmationRequested = false;
    }

    #[Apply(PaymentAbandoned::class)]
    protected function applyAbandoned(): void
    {
        $this->status = PaymentStatus::Abandoned;
    }

    #[Apply]
    protected function applyRefunded(PaymentRefunded $event): void
    {
        $this->refunds[$event->stripeRefundId] = true;
        $this->returned[$event->stripeRefundId] = new MoneyReturned($event->amount, $event->refundedAt, false);
    }

    #[Apply]
    protected function applyRefundFailed(RefundFailed $event): void
    {
        $this->refunds[$event->stripeRefundId] = false;
    }

    #[Apply]
    protected function applyDisputed(PaymentDisputed $event): void
    {
        $this->disputes[$event->stripeDisputeId] = true;
    }

    #[Apply]
    protected function applyDisputeWon(DisputeWon $event): void
    {
        $this->disputes[$event->stripeDisputeId] = false;
    }

    #[Apply]
    protected function applyDisputeLost(DisputeLost $event): void
    {
        $this->disputes[$event->stripeDisputeId] = false;
        $this->returned[$event->stripeDisputeId] = new MoneyReturned($event->amount, $event->lostAt, true);
    }
}
