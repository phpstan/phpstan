<?php declare(strict_types = 1);

namespace App\Migrations;

use App\Infrastructure\Dsql\DsqlPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The invoices in the portal';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $async = $this->platform instanceof DsqlPlatform ? 'ASYNC' : '';

        $this->addSql(<<<'SQL'
            CREATE TABLE portal_invoice (
                payment_id VARCHAR(255) PRIMARY KEY,
                sponsor_id UUID,
                total INT,
                paid_on DATE,
                number VARCHAR(64),
                pdf_path VARCHAR(255)
            )
            SQL);
        $this->addSql("CREATE INDEX $async portal_invoice_sponsor_id ON portal_invoice (sponsor_id)");
    }
}
