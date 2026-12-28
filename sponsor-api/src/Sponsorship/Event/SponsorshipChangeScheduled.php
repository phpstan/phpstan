<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\Plan;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** A change that starts with the next renewal was chosen. */
#[Event('sponsorship.change_scheduled')]
final readonly class SponsorshipChangeScheduled
{
    public function __construct(public Plan $plan, public int $netPrice, public DateTimeImmutable $on)
    {
    }
}
