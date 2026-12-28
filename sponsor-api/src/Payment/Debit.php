<?php declare(strict_types = 1);

namespace App\Payment;

/** What the sponsor finds on their bank statement. */
final readonly class Debit
{
    /** @param string $lastFour digits of the IBAN */
    public function __construct(public string $lastFour, public string $mandateReference)
    {
    }
}
