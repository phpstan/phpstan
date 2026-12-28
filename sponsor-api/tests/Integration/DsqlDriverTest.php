<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Infrastructure\Dsql\DsqlMiddleware;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/** Our driver on PostgreSQL, as far as PostgreSQL behaves like Aurora DSQL. */
#[CoversNothing]
final class DsqlDriverTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => (string) getenv('DATABASE_HOST'),
            'dbname' => (string) getenv('DATABASE_NAME'),
            'user' => (string) getenv('DATABASE_USER'),
            'password' => (string) getenv('DATABASE_PASSWORD'),
        ], new Configuration()->setMiddlewares([new DsqlMiddleware()]));
        $this->connection->executeStatement('DROP TABLE IF EXISTS dsql_driver_test');
        // Aurora DSQL stores each primary key with all other columns included
        $this->connection->executeStatement('CREATE TABLE dsql_driver_test (id INT, name TEXT, PRIMARY KEY (id) INCLUDE (name))');
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DROP TABLE dsql_driver_test');
    }

    public function testFailedNestedTransactionKeepsTheOuterOne(): void
    {
        $this->connection->transactional(static function (Connection $connection): void {
            $connection->insert('dsql_driver_test', ['id' => 1, 'name' => 'outer']);
            try {
                $connection->transactional(static function (Connection $connection): void {
                    $connection->insert('dsql_driver_test', ['id' => 2, 'name' => 'rolled back']);
                    $connection->insert('dsql_driver_test', ['id' => 1, 'name' => 'duplicate']);
                });
                self::fail('The duplicate was saved.');
            } catch (UniqueConstraintViolationException) {
            }

            $connection->transactional(static fn (Connection $connection) => $connection->insert('dsql_driver_test', ['id' => 3, 'name' => 'nested']));
        });

        self::assertSame(['outer', 'nested'], $this->connection->fetchFirstColumn('SELECT name FROM dsql_driver_test ORDER BY id'));
    }

    public function testReadsOnlyTheKeyColumnsOfAPrimaryKey(): void
    {
        $primaryKey = $this->connection->createSchemaManager()->introspectTableByUnquotedName('dsql_driver_test')->getPrimaryKeyConstraint();

        self::assertNotNull($primaryKey);
        self::assertSame(['"id"'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $primaryKey->getColumnNames()));
    }
}
