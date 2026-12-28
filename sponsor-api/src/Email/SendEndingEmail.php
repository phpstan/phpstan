<?php declare(strict_types = 1);

namespace App\Email;

/** The sponsorship may have been cancelled or may have ended. */
final readonly class SendEndingEmail
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
