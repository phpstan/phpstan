<?php declare(strict_types = 1);

namespace App\Invoicing\Event;

use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Attribute\Event;

/** Fakturoid has a credit note for money that we returned or lost, and we have its PDF. */
#[Event('invoice.credit_note_issued')]
final readonly class CreditNoteIssued
{
    /**
     * @param string $reversalId of the refund or the dispute in Stripe
     * @param int $amount euro cents with VAT
     * @param string $issuedOn the day in Prague, as YYYY-MM-DD
     */
    public function __construct(
        public SponsorId $sponsorId,
        public string $reversalId,
        public int $fakturoidId,
        public string $number,
        public int $amount,
        public string $issuedOn,
        public string $pdfPath,
    )
    {
    }
}
