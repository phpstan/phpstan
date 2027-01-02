<?php declare(strict_types = 1);

namespace App\Stripe;

final readonly class StripeSubscriptionChanged
{
    public function __construct(public string $subscriptionId, public string $sponsorshipId)
    {
    }
}
