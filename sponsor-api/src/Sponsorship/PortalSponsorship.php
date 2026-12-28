<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsorship\Event\OneTimeSponsorshipStarted;
use App\Sponsorship\Event\ScheduledChangeDropped;
use App\Sponsorship\Event\SponsorshipAbandoned;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipCancelled;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeScheduled;
use App\Sponsorship\Event\SponsorshipEnded;
use App\Sponsorship\Event\SponsorshipFellOverdue;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\SponsorshipResumed;
use App\Sponsorship\Event\SponsorshipStarted;
use DateTimeImmutable;

/** What the sponsor sees in the portal's Sponsorship tab. */
final readonly class PortalSponsorship
{
    public function __construct(
        public string $id,
        public string $sponsorId,
        public ?Plan $plan,
        public int $netPrice,
        public SponsorshipStatus $status,
        public ?DateTimeImmutable $paidUntil = null,
        public ?Plan $scheduledPlan = null,
    )
    {
    }

    /** The row after the event. Null only before the sponsorship started. */
    public static function project(?self $row, object $event): ?self
    {
        if ($event instanceof SponsorshipStarted) {
            return new self($event->id->toString(), $event->sponsorId->toString(), $event->plan, $event->netPrice, SponsorshipStatus::Started);
        }

        if ($event instanceof OneTimeSponsorshipStarted) {
            return new self($event->id->toString(), $event->sponsorId->toString(), null, $event->netAmount, SponsorshipStatus::Started);
        }

        if ($row === null) {
            return null;
        }

        return match ($event::class) {
            SponsorshipActivated::class => clone($row, ['status' => SponsorshipStatus::Active, 'paidUntil' => $event->period?->end]),
            SponsorshipAbandoned::class => clone($row, ['status' => SponsorshipStatus::Abandoned]),
            SponsorshipRenewed::class => clone($row, [
                'status' => $row->status === SponsorshipStatus::Overdue ? SponsorshipStatus::Active : $row->status,
                'paidUntil' => $event->period->end,
            ]),
            SponsorshipFellOverdue::class => clone($row, [
                'status' => $row->status === SponsorshipStatus::Active ? SponsorshipStatus::Overdue : $row->status,
            ]),
            SponsorshipChanged::class => clone($row, [
                'plan' => $event->plan,
                'netPrice' => $event->netPrice,
                'paidUntil' => $event->period->end,
                'scheduledPlan' => null,
            ]),
            SponsorshipChangeScheduled::class => clone($row, ['scheduledPlan' => $event->plan]),
            ScheduledChangeDropped::class => clone($row, ['scheduledPlan' => null]),
            SponsorshipCancelled::class => clone($row, ['status' => SponsorshipStatus::Cancelled]),
            SponsorshipResumed::class => clone($row, ['status' => SponsorshipStatus::Active]),
            SponsorshipEnded::class => clone($row, ['status' => SponsorshipStatus::Ended]),
            default => $row,
        };
    }
}
