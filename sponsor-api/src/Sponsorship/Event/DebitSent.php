<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** A SEPA debit is on its way, which takes days. Until it arrives or fails, the sponsor cannot change anything. */
#[Event('sponsorship.debit_sent')]
final readonly class DebitSent
{
}
