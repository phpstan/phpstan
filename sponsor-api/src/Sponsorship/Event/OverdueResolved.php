<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** No invoice for a bank transfer is overdue any more: the money arrived, or we wrote the invoice off. */
#[Event('sponsorship.overdue_resolved')]
final readonly class OverdueResolved
{
}
