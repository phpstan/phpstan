<?php declare(strict_types = 1);

namespace App\Access;

/** Sends a code to a new address, or a sign-in link to one that has an account. */
final readonly class SendConfirmationEmail
{
    public function __construct(public string $confirmationId)
    {
    }
}
