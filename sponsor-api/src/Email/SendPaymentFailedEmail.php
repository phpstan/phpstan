<?php declare(strict_types = 1);

namespace App\Email;

/** The card or the bank account of the sponsor was not charged. */
final readonly class SendPaymentFailedEmail
{
    /**
     * @param ?string $debitId of the SEPA debit in Stripe, null for a card, which Stripe charges again by itself
     * @param bool $needsConfirmation whether the bank wants the sponsor to confirm the payment
     */
    public function __construct(public string $paymentId, public ?string $debitId, public bool $needsConfirmation = false)
    {
    }
}
