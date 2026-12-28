<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\PaymentId;
use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\CustomIdBehaviour;

/** Made of what the email is about, so that nobody gets the same one twice. */
final readonly class EmailId implements AggregateRootId
{
    use CustomIdBehaviour;

    public static function ofPayment(PaymentId $paymentId): self
    {
        return new self('payment-' . $paymentId->toString());
    }
}
