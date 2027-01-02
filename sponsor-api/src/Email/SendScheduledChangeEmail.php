<?php declare(strict_types = 1);

namespace App\Email;

/** The sponsor may have scheduled a change for the renewal. */
final readonly class SendScheduledChangeEmail
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
