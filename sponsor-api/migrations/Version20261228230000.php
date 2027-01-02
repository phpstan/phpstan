<?php declare(strict_types = 1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Credit notes among the invoices in the portal';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_invoice RENAME COLUMN payment_id TO id');
        $this->addSql('ALTER TABLE portal_invoice ADD COLUMN credited_payment_id VARCHAR(255)');
    }
}
