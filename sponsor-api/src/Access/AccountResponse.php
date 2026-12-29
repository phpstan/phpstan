<?php declare(strict_types = 1);

namespace App\Access;

use App\Invoicing\InvoiceResponse;
use App\Listing\ListingResponse;
use App\Sponsor\BillingDetails;
use App\Sponsor\PaymentMethodResponse;
use App\Sponsorship\SponsorshipResponse;

final readonly class AccountResponse
{
    /**
     * @param ?PaymentMethodResponse $paymentMethod that pays for the sponsorship
     * @param list<SponsorshipResponse> $sponsorships the oldest first
     * @param ?string $transferDueOn when an unpaid proforma invoice is due, as YYYY-MM-DD
     * @param list<InvoiceResponse> $invoices the latest first
     */
    public function __construct(
        public BillingDetails $billing,
        public ?PaymentMethodResponse $paymentMethod,
        public array $sponsorships,
        public ?string $transferDueOn,
        public array $invoices,
        public ListingResponse $listing,
    )
    {
    }
}
