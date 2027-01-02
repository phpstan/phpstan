<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\SponsorId;
use Doctrine\DBAL\Connection;

/** Which sponsor signs in with an address. The unique index on it keeps the address to one of them. */
final readonly class AccountRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $email): ?SponsorId
    {
        /** @var string|false $id */
        $id = $this->connection->fetchOne('SELECT sponsor_id FROM account WHERE email = ?', [strtolower($email)]);

        return $id === false ? null : SponsorId::fromString($id);
    }

    /**
     * Does nothing when the address belongs to another sponsor, so whoever records the event has to check find() then.
     *
     * A rebuild goes through the old addresses of a sponsor too, and another one may have registered them since.
     */
    public function save(string $sponsorId, string $email): void
    {
        $this->delete($sponsorId);
        $this->connection->executeStatement('INSERT INTO account (sponsor_id, email) VALUES (?, ?) ON CONFLICT (email) DO NOTHING', [$sponsorId, strtolower($email)]);
    }

    public function delete(string $sponsorId): void
    {
        $this->connection->delete('account', ['sponsor_id' => $sponsorId]);
    }
}
