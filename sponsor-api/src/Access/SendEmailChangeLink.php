<?php declare(strict_types = 1);

namespace App\Access;

/** Handled in the queue, so that the answer takes equally long for addresses that have another account. */
final readonly class SendEmailChangeLink
{
    /** @param string $email the new one */
    public function __construct(public string $sponsorId, public string $email)
    {
    }
}
