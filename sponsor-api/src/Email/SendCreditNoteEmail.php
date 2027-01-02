<?php declare(strict_types = 1);

namespace App\Email;

/** The refund or the lost dispute has a credit note, and we have its PDF. */
final readonly class SendCreditNoteEmail
{
    public function __construct(public string $paymentId, public string $reversalId)
    {
    }
}
