<?php declare(strict_types = 1);

namespace App\Invoicing\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The number was written to the Stripe invoice, where the payout report of PHPStan Pro reads it. */
#[Event('invoice.number_shared')]
final readonly class InvoiceNumberShared
{
    public function __construct(public string $number)
    {
    }
}
