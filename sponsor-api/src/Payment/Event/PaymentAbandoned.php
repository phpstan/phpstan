<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The invoice was voided or written off. */
#[Event('payment.abandoned')]
final readonly class PaymentAbandoned
{
}
