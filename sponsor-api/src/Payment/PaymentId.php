<?php declare(strict_types = 1);

namespace App\Payment;

use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\CustomIdBehaviour;

/** The ID of the Stripe invoice, so that simultaneous webhooks cannot create the same payment twice. */
final readonly class PaymentId implements AggregateRootId
{
    use CustomIdBehaviour;
}
