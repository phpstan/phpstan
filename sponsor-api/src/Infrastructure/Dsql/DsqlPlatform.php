<?php declare(strict_types = 1);

namespace App\Infrastructure\Dsql;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * PostgreSQL's platform, including savepoints, which Aurora DSQL supports since 16 December 2026. patchlevel needs them
 * to save events in its own transaction inside ours. Migrations are written in SQL and take care of the dialect.
 */
final class DsqlPlatform extends PostgreSQLPlatform
{
    public function createSchemaManager(Connection $connection): DsqlSchemaManager
    {
        return new DsqlSchemaManager($connection, $this);
    }
}
