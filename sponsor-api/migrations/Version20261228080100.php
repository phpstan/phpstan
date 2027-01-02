<?php declare(strict_types = 1);

namespace App\Migrations;

use App\Infrastructure\Dsql\DsqlPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228080100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The sponsorships shown in the portal';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $async = $this->platform instanceof DsqlPlatform ? 'ASYNC' : '';

        $this->addSql(<<<'SQL'
            CREATE TABLE portal_sponsorship (
                id UUID PRIMARY KEY,
                sponsor_id UUID NOT NULL,
                tier VARCHAR(32),
                frequency VARCHAR(32),
                net_price INT NOT NULL,
                status VARCHAR(32) NOT NULL,
                paid_until TIMESTAMP(0) WITH TIME ZONE,
                scheduled_tier VARCHAR(32),
                scheduled_frequency VARCHAR(32)
            )
            SQL);
        $this->addSql("CREATE INDEX $async portal_sponsorship_sponsor_id ON portal_sponsorship (sponsor_id)");
    }
}
