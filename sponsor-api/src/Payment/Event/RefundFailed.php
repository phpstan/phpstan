<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The refund did not reach the sponsor. */
#[Event('payment.refund_failed')]
final readonly class RefundFailed
{
    public function __construct(public string $stripeRefundId)
    {
    }
}
