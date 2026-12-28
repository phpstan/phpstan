<?php declare(strict_types = 1);

namespace App\Listing;

use App\Sponsorship\SponsorshipStatus;
use App\Sponsorship\Tier;
use Doctrine\DBAL\Connection;

/** Under which name each sponsor is listed. */
final readonly class BackerRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /** @return list<BackerResponse> the ones with a monthly or annual sponsorship that started and has not ended */
    public function findAll(): array
    {
        /** @var list<array{tier: string, name: string, url: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT portal_sponsorship.tier, listing_details.name, listing_details.url
                FROM backer
                JOIN listing_details ON listing_details.id = backer.details_id
                JOIN portal_sponsorship ON portal_sponsorship.sponsor_id = backer.sponsor_id
                WHERE portal_sponsorship.tier IS NOT NULL AND portal_sponsorship.status IN (?, ?, ?)
                ORDER BY portal_sponsorship.id
                SQL,
            [SponsorshipStatus::Active->value, SponsorshipStatus::Overdue->value, SponsorshipStatus::Cancelled->value],
        );

        return array_map(static fn (array $row) => new BackerResponse(Tier::from($row['tier']), $row['name'], $row['url']), $rows);
    }

    public function save(string $sponsorId, string $detailsId): void
    {
        if ($this->connection->update('backer', ['details_id' => $detailsId], ['sponsor_id' => $sponsorId]) === 0) {
            $this->connection->insert('backer', ['sponsor_id' => $sponsorId, 'details_id' => $detailsId]);
        }
    }

    public function delete(string $sponsorId): void
    {
        $this->connection->delete('backer', ['sponsor_id' => $sponsorId]);
    }
}
