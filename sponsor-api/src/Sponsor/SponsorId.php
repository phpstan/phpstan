<?php declare(strict_types = 1);

namespace App\Sponsor;

use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\RamseyUuidV7Behaviour;

final readonly class SponsorId implements AggregateRootId
{
    use RamseyUuidV7Behaviour;
}
