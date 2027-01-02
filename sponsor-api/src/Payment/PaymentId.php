<?php declare(strict_types = 1);

namespace App\Payment;

use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\CustomIdBehaviour;

/** The ID of the Stripe invoice, so that simultaneous webhooks cannot create the same payment twice. A bank transfer has the one of the proforma invoice in Fakturoid. */
final readonly class PaymentId implements AggregateRootId
{
    use CustomIdBehaviour;

    public static function ofFakturoidInvoice(int $id): self
    {
        return new self('fakturoid-' . $id);
    }
}
