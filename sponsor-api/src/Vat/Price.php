<?php declare(strict_types = 1);

namespace App\Vat;

/** Euro cents. Net prices are whole euros, so the VAT is never rounded and always equals Stripe's. */
final readonly class Price
{
    private function __construct(public int $net, public int $vat, public int $total)
    {
    }

    public static function of(int $net, VatTreatment $treatment): self
    {
        $vat = intdiv($net, 100) * $treatment->rate();

        return new self($net, $vat, $net + $vat);
    }

    public static function format(int $cents): string
    {
        return '€' . number_format($cents / 100, 2);
    }
}
