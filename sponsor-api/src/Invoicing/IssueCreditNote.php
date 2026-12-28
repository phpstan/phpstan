<?php declare(strict_types = 1);

namespace App\Invoicing;

/** Money from a payment went back: make sure that there is a credit note for it. */
final readonly class IssueCreditNote
{
    /** @param string $reversalId of the refund or the dispute in Stripe */
    public function __construct(public string $paymentId, public string $reversalId)
    {
    }
}
