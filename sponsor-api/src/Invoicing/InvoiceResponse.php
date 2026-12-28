<?php declare(strict_types = 1);

namespace App\Invoicing;

final readonly class InvoiceResponse
{
    /**
     * @param string $paidOn YYYY-MM-DD
     * @param int $total euro cents, negative on a credit note
     * @param bool $hasPdf false for the few seconds until we have it
     */
    public function __construct(public string $id, public string $number, public string $paidOn, public int $total, public bool $hasPdf, public bool $isCreditNote)
    {
    }
}
