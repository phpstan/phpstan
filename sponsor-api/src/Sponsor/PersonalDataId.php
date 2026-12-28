<?php declare(strict_types = 1);

namespace App\Sponsor;

use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\RamseyUuidV7Behaviour;

/** Points to a row with the name, email, address or VAT ID. Events never hold personal data themselves. */
final readonly class PersonalDataId implements AggregateRootId
{
    use RamseyUuidV7Behaviour;
}
