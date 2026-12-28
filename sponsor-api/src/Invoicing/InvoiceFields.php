<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Vat\VatTreatment;

/** What all our invoices in Fakturoid have in common. Labelled as PHPStan Pro labels its invoices. */
final readonly class InvoiceFields
{
    private const string REVERSE_CHARGE = 'Invoice is in the reverse charge mode. The buyer is obligated to fill in the VAT amounts and pay the tax.';

    /** @return non-empty-list<string> */
    public static function tags(string $kind, VatTreatment $treatment): array
    {
        return ['phpstan-sponsorship', $kind, ...$treatment->invoiceTags()];
    }

    /**
     * @param int $netAmount euro cents
     * @param non-empty-list<string> $tags
     * @param ?int $lineId of an existing generator, to which a line without it would be added
     * @return array<string, mixed> for invoices.json and recurring_generators.json
     */
    public static function of(int $subjectId, int $bankAccountId, string $line, int $netAmount, VatTreatment $treatment, array $tags, string $note = '', ?int $lineId = null): array
    {
        $isReverseCharge = $treatment === VatTreatment::ReverseCharge;

        return [
            'subject_id' => $subjectId,
            'bank_account_id' => $bankAccountId,
            'currency' => 'EUR',
            'language' => 'en',
            'lines' => [($lineId === null ? [] : ['id' => $lineId]) + [
                'name' => $line,
                'quantity' => 1,
                'unit_price' => $netAmount / 100,
                'vat_rate' => $treatment->rate(),
            ]],
            'vat_price_mode' => 'without_vat',
            'transferred_tax_liability' => $isReverseCharge,
            'supply_code' => $isReverseCharge ? 3 : null,
            'oss' => 'disabled',
            'note' => trim($note . ' ' . ($isReverseCharge ? self::REVERSE_CHARGE : '')),
            'tags' => $tags,
        ];
    }
}
