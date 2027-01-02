<?php declare(strict_types = 1);

namespace App\Vat;

/** A VAT ID split the way VIES wants it. */
final readonly class VatId
{
    private function __construct(public string $prefix, public string $number)
    {
    }

    /** Accepts what people type: with or without the prefix, in lower case, with spaces, dots or dashes. */
    public static function fromInput(string $country, string $input): self
    {
        // Greece is GR everywhere but in VAT IDs
        $prefix = $country === 'GR' ? 'EL' : $country;
        $number = strtoupper((string) preg_replace('/[^0-9A-Za-z+*]/', '', $input));

        return new self($prefix, str_starts_with($number, $prefix) ? substr($number, strlen($prefix)) : $number);
    }

    public function toString(): string
    {
        return $this->prefix . $this->number;
    }
}
