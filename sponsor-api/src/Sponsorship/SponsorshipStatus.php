<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsorship\Event\DebitSent;
use App\Sponsorship\Event\FakturoidGeneratorLinked;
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
use App\Sponsorship\Event\StripeSubscriptionLinked;
use App\Sponsorship\Event\UpgradeInvoiced;
use LogicException;

/** The state machine of a sponsorship. */
enum SponsorshipStatus: string
{
    /** The form was submitted and the first payment has not arrived. */
    case Started = 'started';
    /** The SEPA debit for the first period is on its way. */
    case Pending = 'pending';
    case Active = 'active';
    /** A renewal payment failed, or a bank transfer did not arrive in time. */
    case Overdue = 'overdue';
    /** Runs until the end of the paid period. */
    case Cancelled = 'cancelled';
    case Ended = 'ended';
    /** The first payment was never completed. */
    case Abandoned = 'abandoned';

    /** The events that may happen in each status, and the status after them. No other event can be recorded. */
    private const array TRANSITIONS = [
        self::Started->value => [
            StripeSubscriptionLinked::class => self::Started,
            DebitSent::class => self::Pending,
            SponsorshipActivated::class => self::Active,
            SponsorshipAbandoned::class => self::Abandoned,
        ],
        self::Pending->value => [
            SponsorshipActivated::class => self::Active,
            SponsorshipAbandoned::class => self::Abandoned,
        ],
        self::Active->value => [
            FakturoidGeneratorLinked::class => self::Active,
            UpgradeInvoiced::class => self::Active,
            SponsorshipRenewed::class => self::Active,
            SponsorshipChangeRequested::class => self::Active,
            DebitSent::class => self::Active,
            SponsorshipChanged::class => self::Active,
            SponsorshipChangeFailed::class => self::Active,
            SponsorshipChangeScheduled::class => self::Active,
            ScheduledChangeDropped::class => self::Active,
            SponsorshipFellOverdue::class => self::Overdue,
            SponsorshipCancelled::class => self::Cancelled,
            SponsorshipEnded::class => self::Ended,
        ],
        self::Overdue->value => [
            FakturoidGeneratorLinked::class => self::Overdue,
            UpgradeInvoiced::class => self::Overdue,
            OverdueResolved::class => self::Active,
            SponsorshipRenewed::class => self::Active,
            SponsorshipFellOverdue::class => self::Overdue,
            DebitSent::class => self::Overdue,
            SponsorshipChanged::class => self::Overdue,
            SponsorshipChangeFailed::class => self::Overdue,
            ScheduledChangeDropped::class => self::Overdue,
            SponsorshipCancelled::class => self::Cancelled,
            SponsorshipEnded::class => self::Ended,
        ],
        self::Cancelled->value => [
            SponsorshipResumed::class => self::Active,
            // the sponsor may cancel before Fakturoid answers
            FakturoidGeneratorLinked::class => self::Cancelled,
            UpgradeInvoiced::class => self::Cancelled,
            // a payment that was on its way when the sponsor cancelled
            SponsorshipRenewed::class => self::Cancelled,
            SponsorshipChanged::class => self::Cancelled,
            SponsorshipChangeFailed::class => self::Cancelled,
            SponsorshipEnded::class => self::Ended,
        ],
        self::Ended->value => [],
        self::Abandoned->value => [],
    ];

    /** @param class-string $event */
    public function allows(string $event): bool
    {
        return isset(self::TRANSITIONS[$this->value][$event]);
    }

    /** Whether the sponsor has it now or is about to. There is at most one such monthly or annual sponsorship. */
    public function isRunning(): bool
    {
        return match ($this) {
            self::Pending, self::Active, self::Overdue, self::Cancelled => true,
            self::Started, self::Ended, self::Abandoned => false,
        };
    }

    /** Whether a SEPA debit is on its way after the event. */
    public static function isDebitSentAfter(object $event, bool $before): bool
    {
        return match ($event::class) {
            DebitSent::class => true,
            SponsorshipActivated::class,
            SponsorshipAbandoned::class,
            SponsorshipRenewed::class,
            SponsorshipFellOverdue::class,
            SponsorshipChanged::class,
            SponsorshipChangeFailed::class,
            SponsorshipEnded::class => false,
            default => $before,
        };
    }

    public function after(object $event): self
    {
        return self::TRANSITIONS[$this->value][$event::class]
            ?? throw new LogicException(sprintf('%s cannot happen to a sponsorship that is %s.', $event::class, $this->value));
    }
}
