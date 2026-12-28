<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** We removed a bank transfer in Fakturoid that belonged to another invoice. */
#[Event('payment.reverted')]
final readonly class PaymentReverted
{
}
