<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Invoicing\SyncTransfer;
use App\Payment\AbandonOneTimePayment;
use App\Sponsorship\Event\OneTimeSponsorshipStarted;
use App\Sponsorship\Event\ScheduledChangeDropped;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeFailed;
use App\Sponsorship\Event\SponsorshipChangeRequested;
use App\Sponsorship\Event\SponsorshipChangeScheduled;
use App\Sponsorship\Event\SponsorshipEnded;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\SponsorshipStarted;
use DateTimeImmutable;
use LogicException;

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
        public ?Collection $collection = null,
        public bool $isDebitSent = false,
        public ?Plan $requestedPlan = null,
        public ?DateTimeImmutable $endedOn = null,
    )
    {
    }

    /** @param list<self> $sponsorships the oldest first */
    public static function lastPlan(array $sponsorships): ?Plan
    {
        return array_find(array_reverse($sponsorships), static fn (self $sponsorship) => $sponsorship->plan !== null)?->plan;
    }

    public function renewalPlan(): Plan
    {
        return $this->scheduledPlan ?? $this->plan ?? throw new LogicException('A one-time sponsorship is not renewed.');
    }

    /** @param string $time such as "14 days" */
    public function renewsWithin(string $time, DateTimeImmutable $now): bool
    {
        return $this->paidUntil !== null && $now >= $this->paidUntil->modify('-' . $time);
    }

    public function isCancelled(): bool
    {
        return $this->status === SponsorshipStatus::Cancelled;
    }

    /** Whether the last day of a cancelled sponsorship is over. */
    public function hasRunOut(DateTimeImmutable $now): bool
    {
        return $this->isCancelled() && $this->paidUntil !== null && $now >= $this->paidUntil;
    }

    /** One-time sponsorships never prevent another one. */
    public function isRunningPlan(): bool
    {
        return $this->plan !== null && $this->status->isRunning();
    }

    /** The logo may come before we hear about the first payment. */
    public function includesLogo(): bool
    {
        return $this->plan !== null
            && $this->plan->tier->includesLogo()
            && ($this->status === SponsorshipStatus::Started || $this->status->isRunning());
    }

    public function renewalCheck(): CheckRenewal
    {
        return new CheckRenewal($this->id);
    }

    public function abandonment(): AbandonOneTimePayment
    {
        return new AbandonOneTimePayment($this->id);
    }

    public function unpaidEnd(): EndUnpaidRenewal
    {
        return new EndUnpaidRenewal($this->id);
    }

    public function toResponse(): SponsorshipResponse
    {
        return new SponsorshipResponse(
            $this->plan,
            $this->netPrice,
            $this->status,
            $this->paidUntil,
            $this->scheduledPlan,
            $this->collection,
            $this->isDebitSent,
            $this->requestedPlan,
            $this->endedOn,
        );
    }

    public function transferSync(): SyncTransfer
    {
        return new SyncTransfer($this->id);
    }

    /** The row after the event. Null only before the sponsorship started. */
    public static function project(?self $row, object $event, DateTimeImmutable $recordedOn): ?self
    {
        if ($event instanceof SponsorshipStarted) {
            return new self($event->id->toString(), $event->sponsorId->toString(), $event->plan, $event->plan->price, SponsorshipStatus::Started, collection: $event->collection);
        }

        if ($event instanceof OneTimeSponsorshipStarted) {
            return new self($event->id->toString(), $event->sponsorId->toString(), null, $event->netAmount, SponsorshipStatus::Started);
        }

        if ($row === null) {
            return null;
        }

        // we may hear about the last day of a cancelled sponsorship later
        $endedOn = $row->hasRunOut($recordedOn) ? $row->paidUntil : $recordedOn;
        $row = clone($row, [
            'status' => $row->status->after($event),
            'isDebitSent' => SponsorshipStatus::isDebitSentAfter($event, $row->isDebitSent),
        ]);

        return match ($event::class) {
            SponsorshipActivated::class => clone($row, ['paidUntil' => $event->period?->end]),
            SponsorshipRenewed::class => clone($row, ['paidUntil' => $event->period->end]),
            SponsorshipChanged::class => clone($row, [
                'plan' => $event->plan,
                'netPrice' => $event->plan->price,
                'paidUntil' => $event->period->end,
                'scheduledPlan' => null,
                'requestedPlan' => null,
            ]),
            SponsorshipChangeRequested::class => clone($row, ['requestedPlan' => $event->to]),
            SponsorshipChangeFailed::class => clone($row, ['requestedPlan' => null]),
            SponsorshipChangeScheduled::class => clone($row, ['scheduledPlan' => $event->plan]),
            ScheduledChangeDropped::class => clone($row, ['scheduledPlan' => null]),
            SponsorshipEnded::class => clone($row, ['endedOn' => $endedOn]),
            default => $row,
        };
    }
}
