<?php declare(strict_types = 1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEPA debits on their way, and the upgrades they pay for';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_sponsorship ADD COLUMN is_debit_sent BOOLEAN');
        $this->addSql('ALTER TABLE portal_sponsorship ADD COLUMN requested_tier VARCHAR(32)');
        $this->addSql('ALTER TABLE portal_sponsorship ADD COLUMN requested_frequency VARCHAR(32)');
        $this->addSql('ALTER TABLE portal_sponsorship ADD COLUMN requested_price INT');
    }
}
