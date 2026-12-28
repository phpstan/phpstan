<?php declare(strict_types = 1);

namespace App\Payment\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** A SEPA debit was sent to the bank. */
#[Event('payment.processing')]
final readonly class PaymentProcessing
{
    public function __construct(public ?DateTimeImmutable $expectedOn)
    {
    }
}
