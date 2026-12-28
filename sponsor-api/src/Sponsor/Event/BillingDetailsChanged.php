<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PersonalDataId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The billing details were saved in the portal. */
#[Event('sponsor.billing_details_changed')]
final readonly class BillingDetailsChanged
{
    public function __construct(public PersonalDataId $detailsId, public string $country)
    {
    }
}
