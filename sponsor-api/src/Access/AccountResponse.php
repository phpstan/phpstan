<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\BillingDetails;
use App\Sponsorship\SponsorshipResponse;

final readonly class AccountResponse
{
    /** @param list<SponsorshipResponse> $sponsorships the oldest first */
    public function __construct(public BillingDetails $billing, public array $sponsorships)
    {
    }
}
