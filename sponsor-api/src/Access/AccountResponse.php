<?php declare(strict_types = 1);

namespace App\Access;

use App\Invoicing\InvoiceResponse;
use App\Sponsor\BillingDetails;
use App\Sponsor\CardResponse;
use App\Sponsorship\SponsorshipResponse;

final readonly class AccountResponse
{
    /**
     * @param ?CardResponse $card that pays for the sponsorship
     * @param list<SponsorshipResponse> $sponsorships the oldest first
     * @param list<InvoiceResponse> $invoices the latest first
     */
    public function __construct(public BillingDetails $billing, public ?CardResponse $card, public array $sponsorships, public array $invoices)
    {
    }
}
