<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** The personal data was deleted on request. */
#[Event('sponsor.erased')]
final readonly class SponsorErased
{
    public function __construct(public DateTimeImmutable $at)
    {
    }
}
