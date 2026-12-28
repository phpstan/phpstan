<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\BillingDetails;

/** What the form knows about a visitor who is signed in. */
final readonly class SignupFormAccountResponse
{
    public function __construct(public BillingDetails $billing, public bool $isSponsoring)
    {
    }
}
