<?php declare(strict_types = 1);

namespace App\Sponsor;

use Doctrine\DBAL\Connection;

/** Rows are only added, because events point to them, and all rows of a sponsor are deleted when they ask for it. */
final readonly class PersonalDataRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function addBillingDetails(PersonalDataId $id, SponsorId $sponsorId, BillingDetails $details): void
    {
        $this->connection->insert('personal_data', [
            'id' => $id->toString(),
            'sponsor_id' => $sponsorId->toString(),
            'name' => $details->name,
            'email' => $details->email,
            'street' => $details->street,
            'city' => $details->city,
            'postal_code' => $details->postalCode,
            'country' => $details->country,
            'vat_id' => $details->vatId,
        ]);
    }
}
