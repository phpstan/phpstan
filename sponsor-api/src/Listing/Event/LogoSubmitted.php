<?php declare(strict_types = 1);

namespace App\Listing\Event;

use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** The logo is in our storage, and we got it by email. */
#[Event('listing.logo_submitted')]
final readonly class LogoSubmitted
{
    public function __construct(public SponsorId $sponsorId, public string $path, public DateTimeImmutable $at)
    {
    }
}
