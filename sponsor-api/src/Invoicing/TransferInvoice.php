<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Email\SendTransferEmail;
use App\Email\TransferNotice;
use App\Payment\PaymentId;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Sponsorship\TransferUpgrade;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * The current state of an invoice for a bank transfer in Fakturoid.
 *
 * @phpstan-type Json array{id: int, number: string, custom_id: ?string, status: string, issued_on: string, due_on: string, paid_on: ?string, subtotal: numeric-string, total: numeric-string, tags: list<string>, iban: ?string, swift_bic: ?string, variable_symbol: ?string, correction_id: ?int, html_url: string}
 */
final readonly class TransferInvoice
{
    private const string LONG_OVERDUE = '+30 days';

    /**
     * @param string $reference the sponsorship for a yearly invoice, TransferUpgrade::reference() for an extra one
     * @param int $netAmount euro cents
     * @param list<string> $tags
     * @param ?DateTimeImmutable $paidOn null while it is not paid
     * @param bool $isWrittenOff whether we no longer wait for the money
     */
    private function __construct(
        public PaymentId $id,
        public FakturoidInvoice $issued,
        public string $reference,
        public bool $isUpgrade,
        public Tier $tier,
        public int $netAmount,
        public int $totalAmount,
        public VatTreatment $vatTreatment,
        public array $tags,
        public Period $period,
        public ?DateTimeImmutable $paidOn,
        public bool $isOverdue,
        public bool $isWrittenOff,
        private string $dueOn,
        private string $iban,
        private string $bic,
        private string $variableSymbol,
        private string $url,
    )
    {
    }

    /**
     * @param Json $invoice
     * @return ?self null when it does not belong to the sponsorship
     */
    public static function fromFakturoid(array $invoice, SponsorshipId $sponsorshipId): ?self
    {
        $reference = $invoice['custom_id'] ?? '';
        if (!str_starts_with($reference, $sponsorshipId->toString())) {
            return null;
        }

        $utc = new DateTimeZone('UTC');
        $issuedOn = new DateTimeImmutable($invoice['issued_on'], $utc);
        $isUpgrade = $reference !== $sponsorshipId->toString();
        // an invoice of a VAT payer cannot be cancelled, only corrected or marked as uncollectible
        $isWrittenOff = $invoice['status'] === 'uncollectible' || $invoice['correction_id'] !== null;

        return new self(
            PaymentId::ofFakturoidInvoice($invoice['id']),
            new FakturoidInvoice($invoice['id'], $invoice['number']),
            $reference,
            $isUpgrade,
            self::tier($invoice['tags']),
            self::cents($invoice['subtotal']),
            self::cents($invoice['total']),
            VatTreatment::fromInvoiceTags($invoice['tags']),
            $invoice['tags'],
            $isUpgrade ? new Period($issuedOn, TransferUpgrade::endIn($reference)) : Period::yearFrom($issuedOn),
            $invoice['paid_on'] === null ? null : new DateTimeImmutable($invoice['paid_on'], $utc),
            $invoice['status'] === 'overdue' && !$isWrittenOff,
            $isWrittenOff,
            $invoice['due_on'],
            $invoice['iban'] ?? '',
            $invoice['swift_bic'] ?? '',
            $invoice['variable_symbol'] ?? '',
            $invoice['html_url'],
        );
    }

    /** @return list<SendTransferEmail> each is sent once, so it does not matter how many times we ask */
    public function emails(string $pdfPath, DateTimeImmutable $now): array
    {
        if ($this->paidOn !== null || $this->isWrittenOff) {
            return [];
        }

        $notices = [TransferNotice::Issued];
        if ($this->isOverdue) {
            $notices[] = TransferNotice::Overdue;
            if ($now >= new DateTimeImmutable($this->dueOn, new DateTimeZone('UTC'))->modify(self::LONG_OVERDUE)) {
                $notices[] = TransferNotice::LongOverdue;
            }
        }

        return array_map(fn (TransferNotice $notice) => new SendTransferEmail(
            $notice,
            $this->id->toString(),
            $this->issued->number,
            $pdfPath,
            $this->dueOn,
            $this->iban,
            $this->bic,
            $this->variableSymbol,
            $this->url,
        ), $notices);
    }

    /** @param list<string> $tags */
    private static function tier(array $tags): Tier
    {
        return array_find(Tier::cases(), static fn (Tier $tier) => in_array($tier->value, $tags, true))
            ?? throw new UnexpectedValueException('The tags do not say which tier the invoice is for.');
    }

    /** @param numeric-string $euros */
    private static function cents(string $euros): int
    {
        return (int) round($euros * 100);
    }
}
