<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\SponsorId;
use Doctrine\DBAL\Connection;

/** Which sponsor signs in with an address. The unique index on it refuses a second account. */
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

    public function add(string $sponsorId, string $email): void
    {
        $this->connection->insert('account', ['sponsor_id' => $sponsorId, 'email' => strtolower($email)]);
    }

    public function delete(string $sponsorId): void
    {
        $this->connection->delete('account', ['sponsor_id' => $sponsorId]);
    }
}
