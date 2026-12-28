<?php declare(strict_types = 1);

namespace App\Listing\Event;

use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The sponsor no longer wants to be in BACKERS.md. */
#[Event('listing.name_removed')]
final readonly class ListingNameRemoved
{
    public function __construct(public SponsorId $sponsorId)
    {
    }
}
