<?php declare(strict_types = 1);

namespace App\Infrastructure\Database;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Aurora DSQL builds the indexes from a migration in the background. Run this after migrating and before new code starts,
 * because the unique index on the event store is what refuses the second of two simultaneous changes.
 */
#[AsCommand('app:database:wait-for-indexes', 'Waits until all indexes are built')]
final readonly class WaitForIndexesCommand
{
    private const int TIMEOUT_SECONDS = 300;

    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        for ($waited = 0; $waited < self::TIMEOUT_SECONDS; $waited += 2) {
            if ($this->unfinishedIndexes() === []) {
                $io->success('All indexes are built.');

                return Command::SUCCESS;
            }

            sleep(2);
        }

        $io->error(['These indexes are still not valid. SELECT * FROM sys.jobs says why.', ...$this->unfinishedIndexes()]);

        return Command::FAILURE;
    }

    /** @return list<string> */
    private function unfinishedIndexes(): array
    {
        /** @var list<string> $names */
        $names = $this->connection->fetchFirstColumn(
            'SELECT c.relname FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE NOT i.indisvalid',
        );

        return $names;
    }
}
