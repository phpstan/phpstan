<?php declare(strict_types = 1);

namespace App\Vat;

/** Euro cents. The VAT is rounded once for the whole sum, half a cent up, as Stripe and Fakturoid do. */
final readonly class Price
{
    private function __construct(public int $net, public int $vat, public int $total)
    {
    }

    public static function of(int $net, VatTreatment $treatment): self
    {
        $vat = intdiv($net * $treatment->rate() + 50, 100);

        return new self($net, $vat, $net + $vat);
    }

    public static function format(int $cents): string
    {
        return '€' . number_format($cents / 100, 2);
    }
}
