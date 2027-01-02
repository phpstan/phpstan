<?php declare(strict_types = 1);

namespace App\Payment\Event;

use App\Payment\PaymentId;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use Patchlevel\EventSourcing\Attribute\Event;

/** Stripe or Fakturoid has the invoice ready. Amounts are in euro cents. */
#[Event('payment.requested')]
final readonly class PaymentRequested
{
    public function __construct(
        public PaymentId $id,
        public SponsorId $sponsorId,
        public SponsorshipId $sponsorshipId,
        public PaymentPurpose $purpose,
        /** Null for a one-time sponsorship. */
        public ?Tier $tier,
        public int $netAmount,
        public int $totalAmount,
        public VatTreatment $vatTreatment,
        public ?Period $period,
        /** Of a proforma invoice, as YYYY-MM-DD. Null when Stripe charges the payment. */
        public ?string $dueOn = null,
    )
    {
    }
}
