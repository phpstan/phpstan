<?php declare(strict_types = 1);

namespace App\Payment\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** We refunded all or part of the payment in Stripe. */
#[Event('payment.refunded')]
final readonly class PaymentRefunded
{
    public function __construct(public string $stripeRefundId, public int $amount, public DateTimeImmutable $refundedAt)
    {
    }
}
