<?php declare(strict_types = 1);

namespace App\Payment;

use DateTimeImmutable;

/** A refund, or a dispute that we lost. */
final readonly class MoneyReturned
{
    /** @param int $amount euro cents with VAT */
    public function __construct(public int $amount, public DateTimeImmutable $at, public bool $isDispute)
    {
    }
}
