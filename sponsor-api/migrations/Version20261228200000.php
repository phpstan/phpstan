<?php declare(strict_types = 1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The amount that the sponsor chose for the next period';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_sponsorship ADD COLUMN scheduled_price INT');
    }
}
