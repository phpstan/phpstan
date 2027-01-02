<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Vat\VatId;
use App\Vat\VatTreatment;

/** The sponsor as a contact in Fakturoid. */
final readonly class SubjectDraft
{
    /** @return array<string, string|null> the body of POST subjects.json */
    public static function body(SponsorId $sponsorId, BillingDetails $billing, VatTreatment $treatment): array
    {
        return [
            'custom_id' => $sponsorId->toString(),
            'name' => $billing->name,
            'email' => $billing->email,
            'street' => $billing->street,
            'city' => $billing->city,
            'zip' => $billing->postalCode,
            'country' => $billing->country,
            'vat_no' => $billing->vatId === null ? null : match ($treatment) {
                VatTreatment::Czech, VatTreatment::ReverseCharge => VatId::fromInput($billing->country, $billing->vatId)->toString(),
                // VIES did not confirm it, so it must not be on a tax document
                VatTreatment::EuropeanUnion => null,
                VatTreatment::OutsideEuropeanUnion => $billing->vatId,
            },
        ];
    }
}
