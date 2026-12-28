<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The scheduled change will not happen. */
#[Event('sponsorship.scheduled_change_dropped')]
final readonly class ScheduledChangeDropped
{
}
