<?php declare(strict_types = 1);

namespace App\Migrations;

use App\Infrastructure\Dsql\DsqlPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Personal data, which events only point to';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $async = $this->platform instanceof DsqlPlatform ? 'ASYNC' : '';

        $this->addSql(<<<'SQL'
            CREATE TABLE personal_data (
                id UUID PRIMARY KEY,
                sponsor_id UUID NOT NULL,
                name VARCHAR(200),
                email VARCHAR(254),
                street VARCHAR(200),
                city VARCHAR(100),
                postal_code VARCHAR(20),
                country CHAR(2),
                vat_id VARCHAR(32)
            )
            SQL);
        $this->addSql("CREATE INDEX $async personal_data_sponsor_id ON personal_data (sponsor_id)");
    }
}
