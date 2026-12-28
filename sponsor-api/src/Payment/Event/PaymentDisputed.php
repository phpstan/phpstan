<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The bank of the sponsor disputes the payment. */
#[Event('payment.disputed')]
final readonly class PaymentDisputed
{
    public function __construct(public string $stripeDisputeId, public int $amount, public string $reason)
    {
    }
}
