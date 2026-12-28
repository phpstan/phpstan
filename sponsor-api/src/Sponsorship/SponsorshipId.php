<?php declare(strict_types = 1);

namespace App\Sponsorship;

use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\RamseyUuidV7Behaviour;

final readonly class SponsorshipId implements AggregateRootId
{
    use RamseyUuidV7Behaviour;
}
