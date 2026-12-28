<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\UpgradePrice;
use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Stripe\Invoice;
use Stripe\InvoiceLineItem;
use UnexpectedValueException;

/** Reads what Stripe would charge for an upgrade now. */
final readonly class StripeUpgradePrice
{
    public static function fromStripe(Invoice $preview, VatTreatment $treatment): UpgradePrice
    {
        // the negative line is the unused time of the previous plan
        $line = array_find($preview->lines->data, static fn (InvoiceLineItem $line) => $line->amount > 0) ?? throw new UnexpectedValueException('The upgrade costs nothing.');
        $net = $preview->total_excluding_tax ?? $preview->total;

        return new UpgradePrice(Price::of($net, $treatment), $line->amount - $net, new DateTimeImmutable('@' . $line->period->end));
    }
}
