<?php declare(strict_types = 1);

namespace App\Infrastructure\Dsql;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\ServerVersionProvider;
use LogicException;
use Pdo\Pgsql;
use SensitiveParameter;

final class DsqlDriver extends AbstractDriverMiddleware
{
    /**
     * Aurora DSQL refuses DEALLOCATE, which frees server-side prepared statements. In a transaction the refusal rolls
     * everything back while commit() still succeeds. PDO sends no such statements when it does not prepare on the server.
     */
    public function connect(#[SensitiveParameter] array $params): Connection
    {
        $connection = parent::connect($params);
        $pdo = $connection->getNativeConnection();
        if (!$pdo instanceof Pgsql) {
            throw new LogicException('Aurora DSQL needs the pdo_pgsql driver.');
        }

        $pdo->setAttribute(Pgsql::ATTR_DISABLE_PREPARES, true);

        return $connection;
    }

    public function getDatabasePlatform(ServerVersionProvider $versionProvider): DsqlPlatform
    {
        return new DsqlPlatform();
    }
}
