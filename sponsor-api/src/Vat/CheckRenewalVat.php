<?php declare(strict_types = 1);

namespace App\Vat;

/** The sponsorship renews soon: confirm the VAT ID, or tell the sponsor that VAT will be added. */
final readonly class CheckRenewalVat
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
