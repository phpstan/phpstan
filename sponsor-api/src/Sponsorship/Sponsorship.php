<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\SponsorId;
use App\Sponsorship\Event\OneTimeSponsorshipStarted;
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
use DateTimeImmutable;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/**
 * What a sponsor asks for is refused with SponsorshipRefused when the state does not allow it. What Stripe reports has
 * already happened: when we know it, or it no longer matters, nothing is recorded. Webhooks repeat and arrive late.
 */
#[Aggregate('sponsorship')]
final class Sponsorship extends BasicAggregateRoot
{
    public const int MINIMUM_ONE_TIME_AMOUNT = 5_00;
    public const int MAXIMUM_ONE_TIME_AMOUNT = 100_000_00;

    #[Id]
    private SponsorshipId $id;

    private SponsorId $sponsorId;

    private SponsorshipStatus $status;

    /** Null for a one-time sponsorship. */
    private ?Plan $plan = null;

    private ?string $stripeSubscriptionId = null;

    private ?DateTimeImmutable $paidUntil = null;

    /** The upgrade being charged right now. */
    private ?Plan $requestedPlan = null;

    /** The change waiting for the next renewal. */
    private ?Plan $scheduledPlan = null;

    public static function start(SponsorshipId $id, SponsorId $sponsorId, Plan $plan): self
    {
        $self = new self();
        $self->recordThat(new SponsorshipStarted($id, $sponsorId, $plan, $plan->price()));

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

    public function oneTimePaymentArrived(): void
    {
        if ($this->status === SponsorshipStatus::Started) {
            $this->recordThat(new SponsorshipActivated(null));
        }
    }

    /** The payment for the first period or for a renewal arrived. */
    public function periodPaid(Period $period): void
    {
        if ($this->status === SponsorshipStatus::Started) {
            $this->recordThat(new SponsorshipActivated($period));
        } elseif ($this->isRunning() && $period->start >= $this->paidUntil) {
            if ($this->scheduledPlan !== null) {
                $this->recordThat(new SponsorshipChanged($this->scheduledPlan, $this->scheduledPlan->price(), $period, Initiator::Sponsor));
            }

            $this->recordThat(new SponsorshipRenewed($period));
        }
    }

    public function renewalFailed(?DateTimeImmutable $nextAttempt): void
    {
        if ($this->isRunning()) {
            $this->recordThat(new SponsorshipFellOverdue($nextAttempt));
        }
    }

    public function firstPaymentAbandoned(): void
    {
        if ($this->status === SponsorshipStatus::Started) {
            $this->recordThat(new SponsorshipAbandoned());
        }
    }

    public function change(Plan $new): void
    {
        if ($this->status !== SponsorshipStatus::Active || $this->plan === null || $this->paidUntil === null) {
            throw new SponsorshipRefused('Only an active monthly or annual sponsorship can be changed.');
        }

        if ($this->requestedPlan !== null) {
            throw new SponsorshipRefused('The previous change is still being paid.');
        }

        if ($this->plan->equals($new)) {
            throw new SponsorshipRefused('This is already the current plan.');
        }

        if ($this->plan->isUpgradeTo($new)) {
            $this->recordThat(new SponsorshipChangeRequested($this->plan, $new, $new->price()));

            return;
        }

        $this->recordThat(new SponsorshipChangeScheduled($new, $new->price(), $this->paidUntil));
    }

    public function changePaid(Period $period): void
    {
        if ($this->requestedPlan !== null) {
            $this->recordThat(new SponsorshipChanged($this->requestedPlan, $this->requestedPlan->price(), $period, Initiator::Sponsor));
        }
    }

    public function changePaymentFailed(): void
    {
        if ($this->requestedPlan !== null) {
            $this->recordThat(new SponsorshipChangeFailed());
        }
    }

    /**
     * Stripe also reports the changes we asked it for, possibly before their payment. Those are recorded when the
     * payment arrives.
     */
    public function changedInStripe(Plan $plan, Period $period): void
    {
        if ($this->plan === null || !$this->isRunning()) {
            return;
        }

        foreach ([$this->plan, $this->requestedPlan, $this->scheduledPlan] as $known) {
            if ($known?->equals($plan) === true) {
                return;
            }
        }

        $this->recordThat(new SponsorshipChanged($plan, $plan->price(), $period, Initiator::PHPStan));
    }

    public function dropScheduledChange(): void
    {
        if ($this->scheduledPlan === null) {
            throw new SponsorshipRefused('No change is scheduled.');
        }

        $this->recordThat(new ScheduledChangeDropped());
    }

    public function cancel(Initiator $by): void
    {
        if ($this->status === SponsorshipStatus::Cancelled) {
            return;
        }

        if (!$this->isRunning() || $this->paidUntil === null) {
            throw new SponsorshipRefused('Only a running monthly or annual sponsorship can be cancelled.');
        }

        if ($this->scheduledPlan !== null) {
            $this->recordThat(new ScheduledChangeDropped());
        }

        $this->recordThat(new SponsorshipCancelled($this->paidUntil, $by));
    }

    public function resume(DateTimeImmutable $now): void
    {
        if ($this->status !== SponsorshipStatus::Cancelled || $this->paidUntil === null || $now >= $this->paidUntil) {
            throw new SponsorshipRefused('Only a cancelled sponsorship can be resumed, before its last day.');
        }

        $this->recordThat(new SponsorshipResumed($this->paidUntil));
    }

    public function end(EndReason $reason): void
    {
        if ($this->isRunning()) {
            $this->recordThat(new SponsorshipEnded($reason));
        }
    }

    private function isRunning(): bool
    {
        return in_array($this->status, [SponsorshipStatus::Active, SponsorshipStatus::Overdue, SponsorshipStatus::Cancelled], true);
    }

    #[Apply]
    protected function applyStarted(SponsorshipStarted $event): void
    {
        $this->id = $event->id;
        $this->sponsorId = $event->sponsorId;
        $this->plan = $event->plan;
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
        $this->stripeSubscriptionId = $event->stripeSubscriptionId;
    }

    #[Apply]
    protected function applyActivated(SponsorshipActivated $event): void
    {
        $this->status = SponsorshipStatus::Active;
        $this->paidUntil = $event->period?->end;
    }

    #[Apply(SponsorshipAbandoned::class)]
    protected function applyAbandoned(): void
    {
        $this->status = SponsorshipStatus::Abandoned;
    }

    #[Apply]
    protected function applyRenewed(SponsorshipRenewed $event): void
    {
        $this->paidUntil = $event->period->end;
        if ($this->status === SponsorshipStatus::Overdue) {
            $this->status = SponsorshipStatus::Active;
        }
    }

    #[Apply(SponsorshipFellOverdue::class)]
    protected function applyFellOverdue(): void
    {
        if ($this->status === SponsorshipStatus::Active) {
            $this->status = SponsorshipStatus::Overdue;
        }
    }

    #[Apply]
    protected function applyChangeRequested(SponsorshipChangeRequested $event): void
    {
        $this->requestedPlan = $event->to;
    }

    #[Apply]
    protected function applyChanged(SponsorshipChanged $event): void
    {
        $this->plan = $event->plan;
        $this->paidUntil = $event->period->end;
        $this->requestedPlan = null;
        $this->scheduledPlan = null;
    }

    #[Apply(SponsorshipChangeFailed::class)]
    protected function applyChangeFailed(): void
    {
        $this->requestedPlan = null;
    }

    #[Apply]
    protected function applyChangeScheduled(SponsorshipChangeScheduled $event): void
    {
        $this->scheduledPlan = $event->plan;
    }

    #[Apply(ScheduledChangeDropped::class)]
    protected function applyScheduledChangeDropped(): void
    {
        $this->scheduledPlan = null;
    }

    #[Apply(SponsorshipCancelled::class)]
    protected function applyCancelled(): void
    {
        $this->status = SponsorshipStatus::Cancelled;
    }

    #[Apply(SponsorshipResumed::class)]
    protected function applyResumed(): void
    {
        $this->status = SponsorshipStatus::Active;
    }

    #[Apply(SponsorshipEnded::class)]
    protected function applyEnded(): void
    {
        $this->status = SponsorshipStatus::Ended;
    }
}
