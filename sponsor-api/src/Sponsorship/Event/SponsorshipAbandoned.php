<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The first payment was never completed. */
#[Event('sponsorship.abandoned')]
final readonly class SponsorshipAbandoned
{
}
