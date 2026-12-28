<?php declare(strict_types = 1);

namespace App\Sponsorship;

/** A renewal has been unpaid for so long that the sponsorship ends, unless Stripe still tries to charge it. */
final readonly class EndUnpaidRenewal
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
