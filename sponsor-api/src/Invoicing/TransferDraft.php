<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Sponsorship\TransferUpgrade;
use App\Vat\VatTreatment;

/** What we ask Fakturoid to put on the yearly proforma invoices for a bank transfer. The invoice that follows the payment repeats it. */
final readonly class TransferDraft
{
    private const array TO_OUR_ACCOUNT = ['due' => 14, 'payment_method' => 'bank', 'iban_visibility' => 'always'];

    /** @param int $netAmount euro cents a year */
    public function __construct(private Tier $tier, private int $netAmount, private VatTreatment $treatment)
    {
    }

    /**
     * @param string $startDate the day of the first invoice, as YYYY-MM-DD
     * @return array<string, mixed> the body of POST recurring_generators.json
     */
    public function generator(SponsorshipId $id, int $subjectId, int $bankAccountId, string $startDate): array
    {
        return [
            'custom_id' => $id->toString(),
            'name' => 'PHPStan Sponsorship ' . $id->toString(),
            'start_date' => $startDate,
            'months_period' => 12,
            'proforma' => true,
            // ours has the PDF
            'send_email' => false,
        ] + $this->update($subjectId, $bankAccountId);
    }

    /** @return array<string, mixed> the body of PATCH recurring_generators/1.json, for the ones after it */
    public function update(int $subjectId, int $bankAccountId, ?int $lineId = null): array
    {
        // Fakturoid fills in the day on which it issues the invoice
        $line = sprintf('PHPStan Sponsorship: %s, #d#. #m#. #y# - #d#. #m#. #y+1#', $this->tier->label());

        return self::TO_OUR_ACCOUNT + InvoiceFields::of($subjectId, $bankAccountId, $line, $this->netAmount, $this->treatment, $this->tags(), lineId: $lineId);
    }

    /** The tags say everything that can change: the tier and the VAT. */
    public function matches(FakturoidGenerator $generator): bool
    {
        return array_diff($this->tags(), $generator->tags) === [] && array_diff($generator->tags, $this->tags()) === [];
    }

    /** @return array<string, mixed> the body of POST invoices.json, for the rest of a year that started with a lower tier */
    public static function upgrade(string $reference, TransferUpgrade $upgrade, VatTreatment $treatment, int $subjectId, int $bankAccountId): array
    {
        $tier = $upgrade->plan->tier;
        $line = sprintf('PHPStan Sponsorship: %s, %s, less the unused time of the previous plan', $tier->label(), $upgrade->period->toString());

        return ['document_type' => 'proforma', 'custom_id' => $reference] + self::TO_OUR_ACCOUNT
            + InvoiceFields::of($subjectId, $bankAccountId, $line, $upgrade->netAmount, $treatment, InvoiceFields::tags($tier->value, $treatment));
    }

    /** @return non-empty-list<string> */
    private function tags(): array
    {
        return InvoiceFields::tags($this->tier->value, $this->treatment);
    }
}
