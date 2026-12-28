<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\SponsorId;
use App\Sponsorship\Event\DebitSent;
use App\Sponsorship\Event\FakturoidGeneratorLinked;
use App\Sponsorship\Event\OneTimeSponsorshipStarted;
use App\Sponsorship\Event\OverdueResolved;
use App\Sponsorship\Event\ScheduledChangeDropped;
use App\Sponsorship\Event\SponsorshipAbandoned;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipCancelled;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeFailed;
use App\Sponsorship\Event\SponsorshipChangeRequested;
use App\Sponsorship\Event\SponsorshipChangeScheduled;
use App\Sponsorship\Event\SponsorshipEnded;
use App\Sponsorship\Event\SponsorshipFellOverdue;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\SponsorshipResumed;
use App\Sponsorship\Event\SponsorshipStarted;
use App\Sponsorship\Event\StripeSubscriptionLinked;
use App\Sponsorship\Event\UpgradeInvoiced;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/**
 * What a sponsor asks for is refused with SponsorshipRefused when the state does not allow it. What Stripe and Fakturoid
 * report has already happened: when we know it, or it no longer matters, nothing is recorded. Webhooks repeat and arrive late.
 *
 * SponsorshipStatus holds the allowed transitions. Every event passes through it when it is recorded and when it is read.
 */
#[Aggregate('sponsorship')]
final class Sponsorship extends BasicAggregateRoot
{
    public const int MINIMUM_ONE_TIME_AMOUNT = 5_00;
    /** Of one payment, in euro cents without VAT. */
    public const int MAXIMUM_AMOUNT = 100_000_00;
    /** Stripe cannot charge less than €0.50. */
    private const int MINIMUM_UPGRADE_AMOUNT = 1_00;
    /** A debit has to arrive or fail before the renewal, which would otherwise charge the new price already. */
    private const string DEBIT_TAKES = '14 days';

    #[Id]
    private SponsorshipId $id;

    private SponsorId $sponsorId;

    private SponsorshipStatus $status;

    private bool $isDebitSent = false;

    /** Null for a one-time sponsorship. */
    private ?Plan $plan = null;

    /** Null for a one-time sponsorship. */
    private ?Collection $collection = null;

    private ?string $stripeSubscriptionId = null;

    private ?int $fakturoidGeneratorId = null;

    private ?DateTimeImmutable $paidUntil = null;

    /** The upgrade being charged right now. */
    private ?Plan $requestedPlan = null;

    /** The change waiting for the next renewal. */
    private ?Plan $scheduledPlan = null;

    /** @var array<string, TransferUpgrade> by the reference of the invoice that has to be issued */
    private array $uninvoicedUpgrades = [];

    private int $scheduledChanges = 0;

    private int $cancellations = 0;

    private ?EndReason $endReason = null;

    public static function start(SponsorshipId $id, SponsorId $sponsorId, Plan $plan): self
    {
        self::assertOffered($plan);
        $self = new self();
        $self->recordThat(new SponsorshipStarted($id, $sponsorId, $plan, Collection::Stripe));

        return $self;
    }

    /** Runs from the start, because the sponsor gets the invoice only now. */
    public static function startByTransfer(SponsorshipId $id, SponsorId $sponsorId, Plan $plan, string $country, DateTimeImmutable $now): self
    {
        self::assertOffered($plan);
        if (!BankTransfer::isAvailable($plan, $country)) {
            throw new SponsorshipRefused('This sponsorship cannot be paid by bank transfer.');
        }

        $self = new self();
        $self->recordThat(new SponsorshipStarted($id, $sponsorId, $plan, Collection::BankTransfer));
        $today = new DateTimeImmutable($now->setTimezone(new DateTimeZone('Europe/Prague'))->format('Y-m-d'), new DateTimeZone('UTC'));
        $self->recordThat(new SponsorshipActivated(Period::yearFrom($today)));

        return $self;
    }

    public static function startOneTime(SponsorshipId $id, SponsorId $sponsorId, int $netAmount): self
    {
        if ($netAmount < self::MINIMUM_ONE_TIME_AMOUNT) {
            throw new SponsorshipRefused('The smallest one-time sponsorship is €5.');
        }

        $self = new self();
        $self->recordThat(new OneTimeSponsorshipStarted($id, $sponsorId, $netAmount));

        return $self;
    }

    public function sponsorId(): SponsorId
    {
        return $this->sponsorId;
    }

    public function stripeSubscriptionId(): string
    {
        return $this->stripeSubscriptionId ?? throw new LogicException('The sponsorship has no Stripe subscription.');
    }

    public function linkStripeSubscription(string $stripeSubscriptionId): void
    {
        if ($this->stripeSubscriptionId === $stripeSubscriptionId) {
            return;
        }

        if ($this->stripeSubscriptionId !== null) {
            throw new LogicException('The sponsorship already has another Stripe subscription.');
        }

        $this->recordThat(new StripeSubscriptionLinked($stripeSubscriptionId));
    }

    public function isPaidByTransfer(): bool
    {
        return $this->collection === Collection::BankTransfer;
    }

    /** Null until Fakturoid is asked for it. */
    public function fakturoidGeneratorId(): ?int
    {
        return $this->fakturoidGeneratorId;
    }

    public function linkFakturoidGenerator(int $id): void
    {
        if ($this->fakturoidGeneratorId === null) {
            $this->recordThat(new FakturoidGeneratorLinked($id));
        }
    }

    /** @return array<string, TransferUpgrade> by the reference of the invoice */
    public function uninvoicedUpgrades(): array
    {
        return $this->uninvoicedUpgrades;
    }

    public function upgradeInvoiced(string $reference): void
    {
        if (isset($this->uninvoicedUpgrades[$reference])) {
            $this->recordThat(new UpgradeInvoiced($reference));
        }
    }

    /** Whether the period is after the one that runs now. */
    public function isRenewedBy(Period $period): bool
    {
        return $period->start >= $this->paidUntil;
    }

    /** @param bool $isOverdue whether any invoice for a bank transfer is overdue */
    public function transfersChecked(bool $isOverdue): void
    {
        $isKnown = $this->status->allows(OverdueResolved::class);
        if ($isOverdue && !$isKnown && $this->status->allows(SponsorshipFellOverdue::class)) {
            $this->recordThat(new SponsorshipFellOverdue(null));
        } elseif (!$isOverdue && $isKnown) {
            $this->recordThat(new OverdueResolved());
        }
    }

    public function oneTimePaymentArrived(): void
    {
        if ($this->status->allows(SponsorshipActivated::class)) {
            $this->recordThat(new SponsorshipActivated(null));
        }
    }

    /** The payment for the first period or for a renewal arrived, or the next proforma invoice for a bank transfer was issued. */
    public function periodPaid(Period $period): void
    {
        if ($this->status->allows(SponsorshipActivated::class)) {
            $this->recordThat(new SponsorshipActivated($period));
        } elseif ($this->status->allows(SponsorshipRenewed::class) && $this->isRenewedBy($period)) {
            if ($this->scheduledPlan !== null) {
                $this->recordThat(new SponsorshipChanged($this->scheduledPlan, $period, Initiator::Sponsor));
            }

            $this->recordThat(new SponsorshipRenewed($period));
        }
    }

    public function renewalFailed(?DateTimeImmutable $nextAttempt): void
    {
        if ($this->status->allows(SponsorshipFellOverdue::class)) {
            $this->recordThat(new SponsorshipFellOverdue($nextAttempt));
        }
    }

    public function debitSent(): void
    {
        if (!$this->isDebitSent && $this->status->allows(DebitSent::class)) {
            $this->recordThat(new DebitSent());
        }
    }

    public function isDebitSent(): bool
    {
        return $this->isDebitSent;
    }

    public function firstPaymentAbandoned(): void
    {
        if ($this->status->allows(SponsorshipAbandoned::class)) {
            $this->recordThat(new SponsorshipAbandoned());
        }
    }

    /**
     * An upgrade is charged now. Anything else waits for the renewal, and so does an upgrade that would cost next to nothing.
     *
     * It replaces an earlier upgrade that was not paid. One paid by bank transfer starts at once.
     *
     * @param bool $byDebit whether a SEPA debit will pay for it
     */
    public function change(Plan $new, DateTimeImmutable $now, bool $byDebit = false): void
    {
        $this->assertNoDebitSent();
        if (!$this->status->allows(SponsorshipChangeRequested::class) || $this->plan === null || $this->paidUntil === null) {
            throw new SponsorshipRefused('Only an active monthly or annual sponsorship can be changed.');
        }

        $this->assertNotRenewing($now);
        if ($this->plan->equals($new)) {
            throw new SponsorshipRefused('This is already the current plan.');
        }

        if ($this->isPaidByTransfer() && !BankTransfer::pays($new)) {
            throw new SponsorshipRefused('A bank transfer pays only for the annual sponsorship of a company.');
        }

        if ($this->isPaidByTransfer() && $this->fakturoidGeneratorId === null) {
            throw new SponsorshipRefused('The first invoice has not been issued yet.');
        }

        if ($byDebit && !SepaDebit::pays($new)) {
            throw new SponsorshipRefused('A SEPA debit pays only for annual sponsorships up to its limit.');
        }

        self::assertOffered($new);
        $this->changePaymentFailed();
        if ($this->plan->isUpgradeTo($new) && self::isWorthCharging($this->plan, $new, $now, $this->paidUntil, $byDebit)) {
            if ($this->scheduledPlan !== null) {
                $this->recordThat(new ScheduledChangeDropped());
            }

            $this->recordThat(
                $this->isPaidByTransfer()
                    ? new SponsorshipChanged($new, TransferUpgrade::of($this->plan, $new, $now, $this->paidUntil)->period, Initiator::Sponsor)
                    : new SponsorshipChangeRequested($this->plan, $new),
            );

            return;
        }

        $this->recordThat(new SponsorshipChangeScheduled($new, $this->paidUntil));
    }

    /** Null when the sponsorship goes on as it is. */
    public function scheduledChange(): ?ScheduledChange
    {
        return $this->scheduledPlan === null || $this->paidUntil === null ? null : new ScheduledChange($this->scheduledPlan, $this->paidUntil, $this->scheduledChanges);
    }

    private static function isWorthCharging(Plan $from, Plan $to, DateTimeImmutable $now, DateTimeImmutable $paidUntil, bool $byDebit): bool
    {
        // this is less than what a move to annual costs, but even that is always enough
        return $now <= $paidUntil->modify('-' . ($byDebit ? self::DEBIT_TAKES : '1 day'))
            && TransferUpgrade::of($from, $to, $now, $paidUntil)->netAmount >= self::MINIMUM_UPGRADE_AMOUNT;
    }

    /** What the sponsor pays for now. Null for a one-time sponsorship. */
    public function plan(): ?Plan
    {
        return $this->plan;
    }

    /** The upgrade whose payment is not finished. */
    public function requestedPlan(): ?Plan
    {
        return $this->requestedPlan;
    }

    public function changePaid(Period $period): void
    {
        if ($this->requestedPlan !== null && $this->status->allows(SponsorshipChanged::class)) {
            $this->recordThat(new SponsorshipChanged($this->requestedPlan, $period, Initiator::Sponsor));
        }
    }

    public function changePaymentFailed(): void
    {
        if ($this->requestedPlan !== null && $this->status->allows(SponsorshipChangeFailed::class)) {
            $this->recordThat(new SponsorshipChangeFailed());
        }
    }

    /**
     * Stripe also reports the changes we asked it for, possibly before their payment. Those are recorded when the
     * payment arrives.
     *
     * @param Period $period the current one in Stripe, which does not have to be paid when the sponsorship is being renewed
     */
    public function changedInStripe(Plan $plan, Period $period, DateTimeImmutable $now): void
    {
        if ($this->plan === null || $this->paidUntil === null || !$this->status->allows(SponsorshipChanged::class)) {
            return;
        }

        foreach ([$this->plan, $this->requestedPlan, $this->scheduledPlan] as $known) {
            if ($known?->equals($plan) === true) {
                return;
            }
        }

        $this->recordThat(new SponsorshipChanged($plan, $this->isRenewing($now) ? new Period($this->paidUntil, $this->paidUntil) : $period, Initiator::PHPStan));
    }

    public function dropScheduledChange(DateTimeImmutable $now): void
    {
        $this->assertNotRenewing($now);
        if ($this->scheduledPlan === null || !$this->status->allows(ScheduledChangeDropped::class)) {
            throw new SponsorshipRefused('No change is scheduled.');
        }

        $this->recordThat(new ScheduledChangeDropped());
    }

    /** It runs until the end of the paid period. When a card has not paid for the next one, there is none, so it ends now. */
    public function cancel(Initiator $by, DateTimeImmutable $now): void
    {
        if ($this->status === SponsorshipStatus::Cancelled) {
            return;
        }

        if (!$this->status->allows(SponsorshipCancelled::class) || $this->paidUntil === null) {
            throw new SponsorshipRefused('Only a running monthly or annual sponsorship can be cancelled.');
        }

        if ($by === Initiator::Sponsor) {
            $this->assertNoDebitSent();
        }

        if ($this->isPaidByTransfer()) {
            $this->assertNotRenewing($now);
        } elseif ($this->isRenewing($now)) {
            $this->end(EndReason::Cancelled);

            return;
        }

        if ($this->scheduledPlan !== null) {
            $this->recordThat(new ScheduledChangeDropped());
        }

        $this->recordThat(new SponsorshipCancelled($this->paidUntil, $by));
    }

    /**
     * Stripe says whether it will renew the subscription. Once the paid period is over, Stripe already means the end of
     * the next one, and only the payment decides what happens.
     *
     * @param ?Initiator $cancelledBy null when it will be renewed
     */
    public function cancellationReported(?Initiator $cancelledBy, DateTimeImmutable $now): void
    {
        if ($this->isRenewing($now)) {
            return;
        }

        if ($cancelledBy !== null && $this->status->allows(SponsorshipCancelled::class)) {
            $this->cancel($cancelledBy, $now);
        } elseif ($cancelledBy === null && $this->status->allows(SponsorshipResumed::class)) {
            $this->resume($now);
        }
    }

    public function resume(DateTimeImmutable $now): void
    {
        if (!$this->status->allows(SponsorshipResumed::class) || $this->paidUntil === null || $this->isRenewing($now)) {
            throw new SponsorshipRefused('Only a cancelled sponsorship can be resumed, before its last day.');
        }

        $this->recordThat(new SponsorshipResumed($this->paidUntil));
    }

    public function end(EndReason $reason): void
    {
        if ($this->status->allows(SponsorshipEnded::class)) {
            $this->recordThat(new SponsorshipEnded($reason));
        }
    }

    /** Null while there is no end in sight. */
    public function ending(): ?Ending
    {
        return $this->plan !== null && $this->paidUntil !== null && ($this->status === SponsorshipStatus::Cancelled || $this->endReason !== null)
            ? new Ending($this->plan->tier, $this->paidUntil, $this->endReason, $this->cancellations)
            : null;
    }

    /**
     * Whether the paid period is over and we have not heard about the next one.
     *
     * Stripe drafts the invoice an hour before charging it, and by then its price is given. Fakturoid issues it at midnight in Prague.
     */
    public function isRenewing(DateTimeImmutable $now): bool
    {
        return $this->paidUntil !== null && $now >= ($this->isPaidByTransfer() ? $this->paidUntil->modify('-2 hours') : $this->paidUntil);
    }

    /** Whether Stripe has an invoice that waits for its payment, and that already says the VAT. */
    public function isPaymentDue(DateTimeImmutable $now): bool
    {
        return $this->isDebitSent || $this->isRenewing($now);
    }

    private static function assertOffered(Plan $plan): void
    {
        if (!$plan->isOffered()) {
            throw new SponsorshipRefused('This amount does not belong to the tier.');
        }
    }

    /** Stripe can neither stop a debit nor change what it pays for. */
    private function assertNoDebitSent(): void
    {
        if ($this->isDebitSent) {
            throw new SponsorshipRefused('A payment is on its way.');
        }
    }

    private function assertNotRenewing(DateTimeImmutable $now): void
    {
        if ($this->isRenewing($now)) {
            throw new SponsorshipRefused('The sponsorship is being renewed right now.');
        }
    }

    #[Apply]
    protected function applyStarted(SponsorshipStarted $event): void
    {
        $this->id = $event->id;
        $this->sponsorId = $event->sponsorId;
        $this->plan = $event->plan;
        $this->collection = $event->collection;
        $this->status = SponsorshipStatus::Started;
    }

    #[Apply]
    protected function applyOneTimeStarted(OneTimeSponsorshipStarted $event): void
    {
        $this->id = $event->id;
        $this->sponsorId = $event->sponsorId;
        $this->status = SponsorshipStatus::Started;
    }

    #[Apply]
    protected function applyStripeSubscriptionLinked(StripeSubscriptionLinked $event): void
    {
        $this->status = $this->status->after($event);
        $this->stripeSubscriptionId = $event->stripeSubscriptionId;
    }

    #[Apply]
    protected function applyFakturoidGeneratorLinked(FakturoidGeneratorLinked $event): void
    {
        $this->status = $this->status->after($event);
        $this->fakturoidGeneratorId = $event->fakturoidGeneratorId;
    }

    #[Apply]
    protected function applyUpgradeInvoiced(UpgradeInvoiced $event): void
    {
        $this->status = $this->status->after($event);
        unset($this->uninvoicedUpgrades[$event->reference]);
    }

    #[Apply]
    protected function applyActivated(SponsorshipActivated $event): void
    {
        $this->status = $this->status->after($event);
        $this->isDebitSent = SponsorshipStatus::isDebitSentAfter($event, $this->isDebitSent);
        $this->paidUntil = $event->period?->end;
    }

    #[Apply]
    protected function applyRenewed(SponsorshipRenewed $event): void
    {
        $this->status = $this->status->after($event);
        $this->isDebitSent = SponsorshipStatus::isDebitSentAfter($event, $this->isDebitSent);
        $this->paidUntil = $event->period->end;
    }

    #[Apply]
    protected function applyChangeRequested(SponsorshipChangeRequested $event): void
    {
        $this->status = $this->status->after($event);
        $this->requestedPlan = $event->to;
    }

    #[Apply]
    protected function applyChanged(SponsorshipChanged $event): void
    {
        $this->status = $this->status->after($event);
        $this->isDebitSent = SponsorshipStatus::isDebitSentAfter($event, $this->isDebitSent);
        // a change at the renewal is in the invoice for the next year
        if ($this->isPaidByTransfer() && $this->plan !== null && !$this->isRenewedBy($event->period)) {
            $upgrade = TransferUpgrade::of($this->plan, $event->plan, $event->period->start, $event->period->end);
            $this->uninvoicedUpgrades[$upgrade->reference($this->id)] = $upgrade;
        }

        $this->plan = $event->plan;
        $this->paidUntil = $event->period->end;
        $this->requestedPlan = null;
        $this->scheduledPlan = null;
    }

    #[Apply]
    protected function applyChangeFailed(SponsorshipChangeFailed $event): void
    {
        $this->status = $this->status->after($event);
        $this->isDebitSent = SponsorshipStatus::isDebitSentAfter($event, $this->isDebitSent);
        $this->requestedPlan = null;
    }

    #[Apply]
    protected function applyChangeScheduled(SponsorshipChangeScheduled $event): void
    {
        $this->status = $this->status->after($event);
        $this->scheduledPlan = $event->plan;
        $this->scheduledChanges++;
    }

    #[Apply]
    protected function applyScheduledChangeDropped(ScheduledChangeDropped $event): void
    {
        $this->status = $this->status->after($event);
        $this->scheduledPlan = null;
    }

    #[Apply]
    protected function applyCancelled(SponsorshipCancelled $event): void
    {
        $this->status = $this->status->after($event);
        $this->cancellations++;
    }

    #[Apply]
    protected function applyEnded(SponsorshipEnded $event): void
    {
        $this->status = $this->status->after($event);
        $this->isDebitSent = SponsorshipStatus::isDebitSentAfter($event, $this->isDebitSent);
        $this->endReason = $event->reason;
    }

    #[Apply(DebitSent::class)]
    #[Apply(OverdueResolved::class)]
    #[Apply(SponsorshipAbandoned::class)]
    #[Apply(SponsorshipFellOverdue::class)]
    #[Apply(SponsorshipResumed::class)]
    protected function applyTransition(object $event): void
    {
        $this->status = $this->status->after($event);
        $this->isDebitSent = SponsorshipStatus::isDebitSentAfter($event, $this->isDebitSent);
    }
}
