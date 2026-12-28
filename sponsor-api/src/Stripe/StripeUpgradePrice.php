<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Stripe\Invoice;
use Stripe\InvoiceLineItem;
use UnexpectedValueException;

/** What Stripe would charge for an upgrade now. */
final readonly class StripeUpgradePrice
{
    /** @param int $unused what the sponsor paid for the rest of the period, in euro cents without VAT. The price is already lower by it. */
    private function __construct(public Price $price, public int $unused, public DateTimeImmutable $paidUntil)
    {
    }

    public static function fromStripe(Invoice $preview, VatTreatment $treatment): self
    {
        // the negative line is the unused time of the previous plan
        $line = array_find($preview->lines->data, static fn (InvoiceLineItem $line) => $line->amount > 0) ?? throw new UnexpectedValueException('The upgrade costs nothing.');
        $net = $preview->total_excluding_tax ?? $preview->total;

        return new self(Price::of($net, $treatment), $line->amount - $net, new DateTimeImmutable('@' . $line->period->end));
    }
}
