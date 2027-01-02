<?php declare(strict_types = 1);

namespace App\Infrastructure\Dsql;

use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;

/**
 * Aurora DSQL stores every primary key as PRIMARY KEY (key) INCLUDE (all other columns), and DBAL reads the included
 * columns as part of the key. Doctrine Migrations would then consider its own table outdated and refuse to run.
 */
final class DsqlSchemaManager extends PostgreSQLSchemaManager
{
    public function introspectTablePrimaryKeyConstraint(OptionallyQualifiedName $tableName): ?PrimaryKeyConstraint
    {
        $constraint = parent::introspectTablePrimaryKeyConstraint($tableName);
        if ($constraint === null) {
            return null;
        }

        /** @var int|false $keyColumnCount */
        $keyColumnCount = $this->connection->fetchOne(
            'SELECT indnkeyatts FROM pg_index WHERE indisprimary AND indrelid = to_regclass(?)',
            [$tableName->toSQL($this->platform)],
        );

        return $constraint->edit()
            ->setColumnNames(...array_slice($constraint->getColumnNames(), 0, (int) $keyColumnCount))
            ->create();
    }
}
