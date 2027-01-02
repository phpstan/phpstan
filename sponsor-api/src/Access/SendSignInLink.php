<?php declare(strict_types = 1);

namespace App\Access;

/** Handled in the queue, so that the answer takes equally long for addresses we do not know. */
final readonly class SendSignInLink
{
    /** @param bool $fromForm whether the visitor was starting a new sponsorship, unaware of their account */
    public function __construct(public string $email, public bool $fromForm)
    {
    }
}
