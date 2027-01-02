<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** We deleted the invoice in Fakturoid, because the bank transfer belonged to another one. */
#[Event('payment.reverted')]
final readonly class PaymentReverted
{
}
