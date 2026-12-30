<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261230205657 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE custom_kpi_definition (id UUID NOT NULL, label VARCHAR(255) NOT NULL, entite VARCHAR(50) NOT NULL, dimension VARCHAR(50) NOT NULL, metrique VARCHAR(20) NOT NULL, statut_filtre VARCHAR(50) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_id INT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_5748BC88B03A8386 ON custom_kpi_definition (created_by_id)');
        $this->addSql('ALTER TABLE custom_kpi_definition ADD CONSTRAINT FK_5748BC88B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE custom_kpi_definition DROP CONSTRAINT FK_5748BC88B03A8386');
        $this->addSql('DROP TABLE custom_kpi_definition');
    }
}
