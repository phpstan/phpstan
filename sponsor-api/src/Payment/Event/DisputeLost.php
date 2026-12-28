<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The dispute closed against us. */
#[Event('payment.dispute_lost')]
final readonly class DisputeLost
{
    public function __construct(public string $stripeDisputeId)
    {
    }
}
