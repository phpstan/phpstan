<?php declare(strict_types = 1);

namespace App\Payment\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** The bank wants the sponsor to confirm the payment with 3D Secure. */
#[Event('payment.confirmation_requested')]
final readonly class PaymentConfirmationRequested
{
}
