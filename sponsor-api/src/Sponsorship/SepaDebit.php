<?php declare(strict_types = 1);

namespace App\Sponsorship;

/** Which sponsorships can be paid by SEPA Direct Debit. The form repeats it in sponsorPrices.ts. */
final readonly class SepaDebit
{
    /** ISO 3166 codes of the countries where people commonly pay by direct debit. */
    private const array COUNTRIES = ['AT', 'BE', 'DE', 'ES', 'FR', 'IT', 'NL'];

    /** Euro cents without VAT. Stripe debits €10,000 at most, and the VAT may be a part of it. */
    private const int MAXIMUM_PRICE = 8264_00;

    public static function pays(Plan $plan): bool
    {
        return $plan->frequency === Frequency::Annual && $plan->price <= self::MAXIMUM_PRICE;
    }

    public static function isAvailable(Plan $plan, string $country): bool
    {
        return self::pays($plan) && in_array($country, self::COUNTRIES, true);
    }
}
