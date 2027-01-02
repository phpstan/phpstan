<?php declare(strict_types = 1);

namespace App\Invoicing\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** Fakturoid has the invoice as paid. */
#[Event('invoice.settled')]
final readonly class InvoiceSettled
{
    /** @param string $paidOn the day in Prague, as YYYY-MM-DD */
    public function __construct(public string $paidOn)
    {
    }
}
