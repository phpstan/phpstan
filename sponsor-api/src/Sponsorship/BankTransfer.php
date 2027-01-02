<?php declare(strict_types = 1);

namespace App\Sponsorship;

/** Which sponsorships can be paid by bank transfer. The form repeats it in sponsorPrices.ts. */
final readonly class BankTransfer
{
    /** ISO 3166 codes of the countries in SEPA, where a transfer in euros costs next to nothing. */
    private const array SEPA_COUNTRIES = [
        'AD', 'AL', 'AT', 'BE', 'BG', 'CH', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR',
        'GB', 'GR', 'HR', 'HU', 'IE', 'IS', 'IT', 'LI', 'LT', 'LU', 'LV', 'MC', 'MD', 'ME',
        'MK', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'RS', 'SE', 'SI', 'SK', 'SM', 'VA',
    ];

    public static function pays(Plan $plan): bool
    {
        return $plan->frequency === Frequency::Annual && $plan->tier->monthlyPrice() >= Tier::BronzeCompany->monthlyPrice();
    }

    public static function isAvailable(Plan $plan, string $country): bool
    {
        return self::pays($plan) && in_array($country, self::SEPA_COUNTRIES, true);
    }
}
