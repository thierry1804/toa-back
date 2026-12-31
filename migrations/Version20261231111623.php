<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231111623 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE custom_kpi_definition ADD sort_order VARCHAR(20) NOT NULL DEFAULT 'valueDesc'");
        $this->addSql('ALTER TABLE custom_kpi_definition ADD top_n INT DEFAULT NULL');
        $this->addSql("ALTER TABLE custom_kpi_definition ADD color_theme VARCHAR(20) NOT NULL DEFAULT 'default'");
        $this->addSql('ALTER TABLE custom_kpi_definition ADD show_data_labels BOOLEAN NOT NULL DEFAULT false');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE custom_kpi_definition DROP sort_order');
        $this->addSql('ALTER TABLE custom_kpi_definition DROP top_n');
        $this->addSql('ALTER TABLE custom_kpi_definition DROP color_theme');
        $this->addSql('ALTER TABLE custom_kpi_definition DROP show_data_labels');
    }
}
