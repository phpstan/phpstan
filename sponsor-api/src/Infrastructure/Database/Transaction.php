<?php declare(strict_types = 1);

namespace App\Infrastructure\Database;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Patchlevel\EventSourcing\Repository\AggregateOutdated;

/**
 * Saves events, projections and everything else a command changes together.
 *
 * Two simultaneous changes of one aggregate never both succeed. The loser finds out from the unique index on the stream
 * and playhead (AggregateOutdated), from the one of another table (UniqueConstraintViolationException), or from Aurora DSQL when it commits (RetryableException), and starts again. The work
 * therefore has to load its aggregates itself and must not call other services.
 */
final readonly class Transaction
{
    private const int ATTEMPTS = 5;

    public function __construct(private Connection $connection)
    {
    }

    /** @param Closure(): void $work */
    public function run(Closure $work): void
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $this->connection->transactional($work);

                return;
            } catch (AggregateOutdated | RetryableException | UniqueConstraintViolationException $e) {
                if ($attempt === self::ATTEMPTS) {
                    throw $e;
                }

                usleep(random_int(1_000, 10_000 * 2 ** $attempt));
            }
        }
    }
}
