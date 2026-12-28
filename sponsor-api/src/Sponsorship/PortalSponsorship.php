<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsorship\Event\OneTimeSponsorshipStarted;
use App\Sponsorship\Event\ScheduledChangeDropped;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeScheduled;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\SponsorshipStarted;
use App\Vat\CheckRenewalVat;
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

    /** Euro cents without VAT. */
    public function renewalPrice(): int
    {
        return $this->scheduledPlan?->price() ?? $this->netPrice;
    }

    /** One-time sponsorships never prevent another one. */
    public function isRunningPlan(): bool
    {
        return $this->plan !== null && $this->status->isRunning();
    }

    public function vatCheck(): CheckRenewalVat
    {
        return new CheckRenewalVat($this->id);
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

        $row = clone($row, ['status' => $row->status->after($event)]);

        return match ($event::class) {
            SponsorshipActivated::class => clone($row, ['paidUntil' => $event->period?->end]),
            SponsorshipRenewed::class => clone($row, ['paidUntil' => $event->period->end]),
            SponsorshipChanged::class => clone($row, [
                'plan' => $event->plan,
                'netPrice' => $event->netPrice,
                'paidUntil' => $event->period->end,
                'scheduledPlan' => null,
            ]),
            SponsorshipChangeScheduled::class => clone($row, ['scheduledPlan' => $event->plan]),
            ScheduledChangeDropped::class => clone($row, ['scheduledPlan' => null]),
            default => $row,
        };
    }
}
