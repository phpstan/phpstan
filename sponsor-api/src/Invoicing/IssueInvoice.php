<?php declare(strict_types = 1);

namespace App\Invoicing;

/** The payment arrived: make sure that it has an invoice, and that we have its PDF. */
final readonly class IssueInvoice
{
    public function __construct(public string $paymentId)
    {
    }
}
