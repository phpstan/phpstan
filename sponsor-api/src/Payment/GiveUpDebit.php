<?php declare(strict_types = 1);

namespace App\Payment;

/** The bank refused the SEPA debit for the first period or for an upgrade. Stripe would keep its invoice open forever. */
final readonly class GiveUpDebit
{
    public function __construct(public string $paymentId, public string $debitId)
    {
    }
}
