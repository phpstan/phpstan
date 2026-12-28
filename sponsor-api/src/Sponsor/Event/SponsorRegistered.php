<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PersonalDataId;
use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The form was submitted, before any call to Stripe. */
#[Event('sponsor.registered')]
final readonly class SponsorRegistered
{
    public function __construct(public SponsorId $id, public PersonalDataId $detailsId, public string $country)
    {
    }
}
