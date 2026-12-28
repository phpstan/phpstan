<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\Initiator;
use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use Patchlevel\EventSourcing\Attribute\Event;

/** An upgrade was paid, a scheduled change started, or we changed the plan in Stripe. */
#[Event('sponsorship.changed')]
final readonly class SponsorshipChanged
{
    public function __construct(public Plan $plan, public int $netPrice, public Period $period, public Initiator $by)
    {
    }
}
