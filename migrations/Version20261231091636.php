<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261231091636 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE custom_kpi_definition ADD display_type VARCHAR(20) NOT NULL DEFAULT 'table'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE custom_kpi_definition DROP display_type');
    }
}
