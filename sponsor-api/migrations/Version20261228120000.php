<?php declare(strict_types = 1);

namespace App\Migrations;

use App\Infrastructure\Dsql\DsqlPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Accounts, emailed codes, and the counters of the rate limiter';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $async = $this->platform instanceof DsqlPlatform ? 'ASYNC' : '';

        $this->addSql('CREATE TABLE account (sponsor_id UUID PRIMARY KEY, email VARCHAR(254) NOT NULL)');
        $this->addSql("CREATE UNIQUE INDEX $async account_email ON account (email)");
        $this->addSql(<<<'SQL'
            CREATE TABLE email_confirmation (
                id UUID PRIMARY KEY,
                email VARCHAR(254) NOT NULL,
                code_hash CHAR(64),
                attempts INT NOT NULL,
                expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL
            )
            SQL);
        // as DoctrineDbalAdapter::configureSchema() defines it
        $this->addSql(<<<'SQL'
            CREATE TABLE cache_items (
                item_id VARCHAR(255) PRIMARY KEY,
                item_data BYTEA NOT NULL,
                item_lifetime INT,
                item_time INT NOT NULL
            )
            SQL);
    }
}
