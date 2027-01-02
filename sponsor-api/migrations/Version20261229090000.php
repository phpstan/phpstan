<?php declare(strict_types = 1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'When a sponsorship ended, and when a proforma invoice is due';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_sponsorship ADD COLUMN ended_on TIMESTAMP(0) WITH TIME ZONE');
        $this->addSql('ALTER TABLE portal_invoice ADD COLUMN due_on DATE');
    }
}
