<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\Plan;
use Patchlevel\EventSourcing\Attribute\Event;

/** An upgrade was chosen and is about to be charged. */
#[Event('sponsorship.change_requested')]
final readonly class SponsorshipChangeRequested
{
    public function __construct(public Plan $from, public Plan $to, public int $netPrice)
    {
    }
}
