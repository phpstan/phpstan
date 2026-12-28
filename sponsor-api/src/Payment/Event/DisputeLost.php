<?php declare(strict_types = 1);

namespace App\Payment\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** The dispute closed against us, and the bank took the money back. */
#[Event('payment.dispute_lost')]
final readonly class DisputeLost
{
    public function __construct(public string $stripeDisputeId, public int $amount, public DateTimeImmutable $lostAt)
    {
    }
}
