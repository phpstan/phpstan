<?php declare(strict_types = 1);

namespace App\Infrastructure\Dsql;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

/**
 * Doctrine DBAL on Amazon Aurora DSQL, which speaks PostgreSQL's protocol. It covers what this app needs: queries,
 * nested transactions and running Doctrine Migrations written in SQL, but no generated or compared schemas.
 */
final readonly class DsqlMiddleware implements Middleware
{
    public function wrap(Driver $driver): DsqlDriver
    {
        return new DsqlDriver($driver);
    }
}
