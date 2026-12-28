<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsor\SponsorId;
use App\Sponsorship\Collection;
use App\Sponsorship\Plan;
use App\Sponsorship\SponsorshipId;
use Patchlevel\EventSourcing\Attribute\Event;

/** A monthly or annual form was submitted. */
#[Event('sponsorship.started')]
final readonly class SponsorshipStarted
{
    public function __construct(
        public SponsorshipId $id,
        public SponsorId $sponsorId,
        public Plan $plan,
        public int $netPrice,
        public Collection $collection,
    )
    {
    }
}
