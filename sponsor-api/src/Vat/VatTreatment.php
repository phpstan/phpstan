<?php declare(strict_types = 1);

namespace App\Vat;

use UnexpectedValueException;

/** How a sponsorship is taxed. It decides the VAT rate, and how the invoice is labelled in Fakturoid. */
enum VatTreatment: string
{
    case Czech = 'czech';
    /** An EU business whose VAT ID VIES confirmed pays the VAT itself. */
    case ReverseCharge = 'reverse-charge';
    /** Anyone else in the EU pays Czech VAT, because OSS is off. */
    case EuropeanUnion = 'eu';
    case OutsideEuropeanUnion = 'non-eu';

    private const int CZECH_RATE = 21;

    /** ISO 3166 codes without Czechia. */
    private const array OTHER_EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'CY', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    /** Whether decide() needs VIES's answer. */
    public static function needsVies(string $country, ?string $vatId): bool
    {
        return $vatId !== null && in_array($country, self::OTHER_EU_COUNTRIES, true);
    }

    /** @param ?ViesAnswer $vies null when VIES was not asked */
    public static function decide(string $country, ?ViesAnswer $vies): self
    {
        if ($country === 'CZ') {
            return self::Czech;
        }

        if (!in_array($country, self::OTHER_EU_COUNTRIES, true)) {
            return self::OutsideEuropeanUnion;
        }

        return $vies === ViesAnswer::Registered ? self::ReverseCharge : self::EuropeanUnion;
    }

    /**
     * How a change in the middle of a period is taxed. VAT may be added to it, but is removed only at the renewal: Stripe
     * credits the unused time with the VAT it was charged with, and one invoice cannot have both.
     */
    public function afterPayingAs(self $charged): self
    {
        return $this->rate() < $charged->rate() ? $charged : $this;
    }

    public function rate(): int
    {
        return match ($this) {
            self::Czech, self::EuropeanUnion => self::CZECH_RATE,
            self::ReverseCharge, self::OutsideEuropeanUnion => 0,
        };
    }

    /** @param list<string> $tags of a Fakturoid invoice, which may have others too */
    public static function fromInvoiceTags(array $tags): self
    {
        // before the EU without it, whose tag it has too
        foreach ([self::ReverseCharge, self::Czech, self::EuropeanUnion, self::OutsideEuropeanUnion] as $treatment) {
            if (array_diff($treatment->invoiceTags(), $tags) === []) {
                return $treatment;
            }
        }

        throw new UnexpectedValueException('The tags do not say how the invoice is taxed.');
    }

    /** @return non-empty-list<string> the tags of the Fakturoid invoice, the same as PHPStan Pro uses */
    public function invoiceTags(): array
    {
        return match ($this) {
            self::Czech => ['customer-cz'],
            self::ReverseCharge => ['customer-eu', 'reverse-charge'],
            self::EuropeanUnion => ['customer-eu'],
            self::OutsideEuropeanUnion => ['customer-non-eu'],
        };
    }
}
