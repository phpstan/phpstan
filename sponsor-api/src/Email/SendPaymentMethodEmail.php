<?php declare(strict_types = 1);

namespace App\Email;

/** The sponsor chose another card or IBAN in the portal. */
final readonly class SendPaymentMethodEmail
{
    public function __construct(public string $sponsorId)
    {
    }
}
