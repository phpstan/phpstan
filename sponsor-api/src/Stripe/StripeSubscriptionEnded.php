<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\EndReason;

final readonly class StripeSubscriptionEnded
{
    public function __construct(public string $sponsorshipId, public EndReason $reason)
    {
    }
}
