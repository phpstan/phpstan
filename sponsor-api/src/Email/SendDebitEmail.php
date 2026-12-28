<?php declare(strict_types = 1);

namespace App\Email;

/** The SEPA debit for the first period is on its way. */
final readonly class SendDebitEmail
{
    public function __construct(public string $paymentId)
    {
    }
}
