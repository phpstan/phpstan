<?php declare(strict_types = 1);

namespace App\Payment\Event;

use App\Payment\PaymentMethodType;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** The money arrived. A bank transfer has no Stripe charge. */
#[Event('payment.succeeded')]
final readonly class PaymentSucceeded
{
    public function __construct(public DateTimeImmutable $paidAt, public PaymentMethodType $method, public ?string $stripeChargeId)
    {
    }
}
