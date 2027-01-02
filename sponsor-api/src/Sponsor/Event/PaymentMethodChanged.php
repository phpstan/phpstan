<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PaymentMethod;
use Patchlevel\EventSourcing\Attribute\Event;

/** A card or IBAN was saved. */
#[Event('sponsor.payment_method_changed')]
final readonly class PaymentMethodChanged
{
    public function __construct(public PaymentMethod $paymentMethod)
    {
    }
}
