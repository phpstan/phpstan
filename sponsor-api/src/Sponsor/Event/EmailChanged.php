<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PersonalDataId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The link sent to the new address was opened. Nothing but the address is different in the new details. */
#[Event('sponsor.email_changed')]
final readonly class EmailChanged
{
    public function __construct(public PersonalDataId $detailsId)
    {
    }
}
