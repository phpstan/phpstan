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
 * The current state of a proforma invoice for a bank transfer in Fakturoid. Once it is paid, Fakturoid issues the invoice.
 *
 * @phpstan-type Json array{id: int, document_type: string, related_id: ?int, number: string, custom_id: ?string, status: string, issued_on: string, due_on: string, paid_on: ?string, subtotal: numeric-string, total: numeric-string, tags: list<string>, iban: ?string, swift_bic: ?string, variable_symbol: ?string, html_url: string}
 */
final readonly class TransferInvoice
{
    private const string LONG_OVERDUE = '+30 days';

    /**
     * @param ?FakturoidInvoice $invoice null until it is issued
     * @param string $reference the sponsorship for a yearly one, TransferUpgrade::reference() for an extra one
     * @param int $netAmount euro cents
     * @param list<string> $tags
     * @param ?DateTimeImmutable $paidOn null while it is not paid
     * @param bool $isWrittenOff whether we no longer wait for the money, because it was cancelled or marked as uncollectible
     * @param string $dueOn as YYYY-MM-DD
     */
    private function __construct(
        public PaymentId $id,
        public FakturoidInvoice $proforma,
        public ?FakturoidInvoice $invoice,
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
        public string $dueOn,
        private string $iban,
        private string $bic,
        private string $variableSymbol,
        private string $url,
    )
    {
    }

    /**
     * @param list<Json> $documents of the sponsor, of any kind
     * @return list<self> those of the sponsorship, the oldest first
     */
    public static function listFromFakturoid(array $documents, SponsorshipId $sponsorshipId): array
    {
        $issued = [];
        $proformas = [];
        foreach ($documents as $document) {
            // both have the same custom_id
            if ($document['document_type'] !== 'proforma') {
                $issued[] = new FakturoidInvoice($document['id'], $document['number']);
            } elseif (str_starts_with($document['custom_id'] ?? '', $sponsorshipId->toString())) {
                $proformas[$document['id']] = $document;
            }
        }

        ksort($proformas);

        return array_map(
            static fn (array $proforma) => self::fromProforma(
                $proforma,
                array_find($issued, static fn (FakturoidInvoice $invoice) => $invoice->id === $proforma['related_id']),
                $sponsorshipId,
            ),
            array_values($proformas),
        );
    }

    /** @param Json $proforma */
    private static function fromProforma(array $proforma, ?FakturoidInvoice $invoice, SponsorshipId $sponsorshipId): self
    {
        $reference = $proforma['custom_id'] ?? '';
        $utc = new DateTimeZone('UTC');
        $issuedOn = new DateTimeImmutable($proforma['issued_on'], $utc);
        $isUpgrade = $reference !== $sponsorshipId->toString();

        return new self(
            PaymentId::ofFakturoidInvoice($proforma['id']),
            new FakturoidInvoice($proforma['id'], $proforma['number']),
            $invoice,
            $reference,
            $isUpgrade,
            self::tier($proforma['tags']),
            self::cents($proforma['subtotal']),
            self::cents($proforma['total']),
            VatTreatment::fromInvoiceTags($proforma['tags']),
            $proforma['tags'],
            $isUpgrade ? new Period($issuedOn, TransferUpgrade::endIn($reference)) : Period::yearFrom($issuedOn),
            $proforma['paid_on'] === null ? null : new DateTimeImmutable($proforma['paid_on'], $utc),
            $proforma['status'] === 'overdue',
            in_array($proforma['status'], ['cancelled', 'uncollectible'], true),
            $proforma['due_on'],
            $proforma['iban'] ?? '',
            $proforma['swift_bic'] ?? '',
            $proforma['variable_symbol'] ?? '',
            $proforma['html_url'],
        );
    }

    public function isOpen(): bool
    {
        return $this->paidOn === null && !$this->isWrittenOff;
    }

    /**
     * Whether a cancelled sponsorship has no paid year to run until the end of.
     *
     * @param list<self> $invoices the oldest first
     */
    public static function isYearUnpaid(array $invoices): bool
    {
        return array_find(array_reverse($invoices), static fn (self $invoice) => !$invoice->isUpgrade)?->isOpen() ?? false;
    }

    public function pdfPath(): string
    {
        return $this->id->toString() . '-proforma.pdf';
    }

    /** @return list<SendTransferEmail> each is sent once, so it does not matter how many times we ask */
    public function emails(DateTimeImmutable $now): array
    {
        if (!$this->isOpen()) {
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
            $this->proforma->number,
            $this->pdfPath(),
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
