<?php declare(strict_types = 1);

namespace App\Email;

/** The payment has an invoice, and we have its PDF. */
final readonly class SendPaymentEmail
{
    public function __construct(public string $paymentId, public int $fakturoidId, public string $invoiceNumber, public string $pdfPath)
    {
    }
}
