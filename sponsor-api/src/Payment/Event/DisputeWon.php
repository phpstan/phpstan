<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The dispute closed in our favour. */
#[Event('payment.dispute_won')]
final readonly class DisputeWon
{
    public function __construct(public string $stripeDisputeId)
    {
    }
}
