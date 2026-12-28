<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** Stripe created the subscription. */
#[Event('sponsorship.stripe_subscription_linked')]
final readonly class StripeSubscriptionLinked
{
    public function __construct(public string $stripeSubscriptionId)
    {
    }
}
