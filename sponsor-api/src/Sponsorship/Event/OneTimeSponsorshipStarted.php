<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsor\SponsorId;
use App\Sponsorship\SponsorshipId;
use Patchlevel\EventSourcing\Attribute\Event;

/** A one-time form was submitted. */
#[Event('sponsorship.one_time_started')]
final readonly class OneTimeSponsorshipStarted
{
    public function __construct(
        public SponsorshipId $id,
        public SponsorId $sponsorId,
        public int $netAmount,
    )
    {
    }
}
