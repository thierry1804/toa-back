<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Réponse « Les dangers sont-ils efficacement maîtrisés ? » enregistrée sur l'intervention. */
final class Version20261209090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Intervention : réponse sur la maîtrise des dangers et évaluation associée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention ADD dangers_maitrises BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE intervention ADD evaluation_dangers JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention DROP dangers_maitrises');
        $this->addSql('ALTER TABLE intervention DROP evaluation_dangers');
    }
}
