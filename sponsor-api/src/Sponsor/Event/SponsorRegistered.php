<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PersonalDataId;
use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The email was confirmed in the form. The sponsor may never pay. */
#[Event('sponsor.registered')]
final readonly class SponsorRegistered
{
    public function __construct(public SponsorId $id, public PersonalDataId $detailsId, public string $country)
    {
    }
}
