<?php declare(strict_types = 1);

namespace App\Invoicing\Event;

use App\Payment\PaymentId;
use App\Vat\VatTreatment;
use Patchlevel\EventSourcing\Attribute\Event;

/** Fakturoid created the invoice. */
#[Event('invoice.issued')]
final readonly class InvoiceIssued
{
    /** @param list<string> $tags */
    public function __construct(
        public PaymentId $paymentId,
        public int $fakturoidId,
        public string $number,
        public VatTreatment $vatTreatment,
        public array $tags,
    )
    {
    }
}
