<?php declare(strict_types = 1);

namespace App\Payment;

use RuntimeException;

/** Stripe's webhooks arrived out of order. Handle this one again later. */
final class PaymentNotSucceededYet extends RuntimeException
{
}
