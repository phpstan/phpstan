<?php declare(strict_types = 1);

namespace App\Payment\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** The card or debit was refused. Without a next attempt, Stripe will not try again. */
#[Event('payment.failed')]
final readonly class PaymentFailed
{
    public function __construct(public int $attempt, public string $reason, public ?DateTimeImmutable $nextAttempt)
    {
    }
}
