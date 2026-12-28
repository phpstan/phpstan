<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** A cancellation was taken back before the last day. */
#[Event('sponsorship.resumed')]
final readonly class SponsorshipResumed
{
    public function __construct(public DateTimeImmutable $nextRenewal)
    {
    }
}
