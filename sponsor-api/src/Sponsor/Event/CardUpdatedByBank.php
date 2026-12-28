<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PaymentMethod;
use Patchlevel\EventSourcing\Attribute\Event;

/** The bank replaced the card and Stripe took over the new one. */
#[Event('sponsor.card_updated_by_bank')]
final readonly class CardUpdatedByBank
{
    public function __construct(public PaymentMethod $card)
    {
    }
}
