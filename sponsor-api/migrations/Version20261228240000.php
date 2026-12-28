<?php declare(strict_types = 1);

namespace App\Migrations;

use App\Infrastructure\Dsql\DsqlPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228240000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The names in BACKERS.md';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $async = $this->platform instanceof DsqlPlatform ? 'ASYNC' : '';

        $this->addSql('CREATE TABLE listing_details (id UUID PRIMARY KEY, sponsor_id UUID NOT NULL, name VARCHAR(100) NOT NULL, url VARCHAR(500))');
        $this->addSql("CREATE INDEX $async listing_details_sponsor_id ON listing_details (sponsor_id)");
        $this->addSql('CREATE TABLE backer (sponsor_id UUID PRIMARY KEY, details_id UUID NOT NULL)');
    }
}
