<?php declare(strict_types = 1);

namespace App\Sponsorship;

/** The sponsorship renews soon: confirm the VAT ID, and tell the sponsor what to expect. */
final readonly class CheckRenewal
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
