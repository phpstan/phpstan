<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The payment for the upgrade was refused. */
#[Event('sponsorship.change_failed')]
final readonly class SponsorshipChangeFailed
{
}
