<?php declare(strict_types = 1);

namespace App\Access;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final readonly class EmailConfirmationRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function add(EmailConfirmation $confirmation): void
    {
        $this->connection->insert('email_confirmation', [
            'id' => $confirmation->id,
            'email' => $confirmation->email,
            'code_hash' => $confirmation->codeHash,
            'attempts' => $confirmation->attempts,
            'expires_at' => $confirmation->expiresAt->format(DATE_ATOM),
        ]);
    }

    public function find(string $id): ?EmailConfirmation
    {
        /** @var array{id: string, email: string, code_hash: ?string, attempts: int, expires_at: string}|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM email_confirmation WHERE id = ?', [$id]);

        return $row === false
            ? null
            : new EmailConfirmation($row['id'], $row['email'], $row['code_hash'], $row['attempts'], new DateTimeImmutable($row['expires_at']));
    }

    public function setCode(string $id, string $codeHash): void
    {
        $this->connection->update('email_confirmation', ['code_hash' => $codeHash], ['id' => $id]);
    }

    /** Counted before the code is compared, so that simultaneous guesses count too. */
    public function countAttempt(string $id): void
    {
        $this->connection->executeStatement('UPDATE email_confirmation SET attempts = attempts + 1 WHERE id = ?', [$id]);
    }

    public function delete(string $id): void
    {
        $this->connection->delete('email_confirmation', ['id' => $id]);
    }

    public function deleteExpired(DateTimeImmutable $now): void
    {
        $this->connection->executeStatement('DELETE FROM email_confirmation WHERE expires_at < ?', [$now->format(DATE_ATOM)]);
    }
}
