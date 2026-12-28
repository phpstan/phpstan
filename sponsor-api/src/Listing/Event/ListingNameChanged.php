<?php declare(strict_types = 1);

namespace App\Listing\Event;

use App\Sponsor\PersonalDataId;
use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The sponsor wants to be in BACKERS.md under this name. */
#[Event('listing.name_changed')]
final readonly class ListingNameChanged
{
    public function __construct(public SponsorId $sponsorId, public PersonalDataId $detailsId)
    {
    }
}
