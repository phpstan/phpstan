<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Listing\ListingDetails;
use Doctrine\DBAL\Connection;
use RuntimeException;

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

    public function billingDetails(PersonalDataId $id): BillingDetails
    {
        /** @var array{name: string, email: string, street: string, city: string, postal_code: string, country: string, vat_id: ?string}|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM personal_data WHERE id = ?', [$id->toString()]);
        if ($row === false) {
            throw new RuntimeException(sprintf('The billing details %s were deleted.', $id->toString()));
        }

        return new BillingDetails($row['name'], $row['email'], $row['street'], $row['city'], $row['postal_code'], $row['country'], $row['vat_id']);
    }

    public function addListingDetails(PersonalDataId $id, SponsorId $sponsorId, ListingDetails $details): void
    {
        $this->connection->insert('listing_details', [
            'id' => $id->toString(),
            'sponsor_id' => $sponsorId->toString(),
            'name' => $details->name,
            'url' => $details->url,
        ]);
    }

    public function listingDetails(PersonalDataId $id): ListingDetails
    {
        /** @var array{name: string, url: ?string}|false $row */
        $row = $this->connection->fetchAssociative('SELECT name, url FROM listing_details WHERE id = ?', [$id->toString()]);
        if ($row === false) {
            throw new RuntimeException(sprintf('The listing details %s were deleted.', $id->toString()));
        }

        return new ListingDetails($row['name'], $row['url']);
    }
}
