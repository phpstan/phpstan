<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** Stripe created the customer. */
#[Event('sponsor.stripe_customer_linked')]
final readonly class StripeCustomerLinked
{
    public function __construct(public string $stripeCustomerId)
    {
    }
}
