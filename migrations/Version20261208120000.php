<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Un permis Général peut désormais porter un permis Hauteur ET un permis
 * Électrique : la place unique « spécialisé » est remplacée par deux places.
 */
final class Version20261208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Groupe de permis : places distinctes Hauteur et Électrique';
    }

    public function up(Schema $schema): void
    {
        foreach (['hauteur' => ['HAUTEUR', 'uniq_1304200d7a508703'], 'electrique' => ['ELECTRIQUE', 'uniq_1304200d3d04f51e']] as $place => [$type, $index]) {
            $this->addSql("ALTER TABLE permit_travail_groupe ADD permit_{$place}_id UUID DEFAULT NULL");
            $this->addSql("UPDATE permit_travail_groupe g SET permit_{$place}_id = p.id FROM permit_travail p WHERE p.id = g.permit_specialise_id AND p.type = '{$type}'");
            $this->addSql("ALTER TABLE permit_travail_groupe ADD CONSTRAINT fk_groupe_permit_{$place} FOREIGN KEY (permit_{$place}_id) REFERENCES permit_travail (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE");
            $this->addSql("CREATE UNIQUE INDEX {$index} ON permit_travail_groupe (permit_{$place}_id)");
        }

        $this->addSql('ALTER TABLE permit_travail_groupe DROP permit_specialise_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE permit_travail_groupe ADD permit_specialise_id UUID DEFAULT NULL');
        // Un groupe portant les deux permis ne conserve que le Hauteur.
        $this->addSql('UPDATE permit_travail_groupe SET permit_specialise_id = COALESCE(permit_hauteur_id, permit_electrique_id)');
        $this->addSql('ALTER TABLE permit_travail_groupe ADD CONSTRAINT fk_groupe_permit_specialise FOREIGN KEY (permit_specialise_id) REFERENCES permit_travail (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE UNIQUE INDEX uniq_1304200dbdb2e57b ON permit_travail_groupe (permit_specialise_id)');
        $this->addSql('ALTER TABLE permit_travail_groupe DROP permit_hauteur_id');
        $this->addSql('ALTER TABLE permit_travail_groupe DROP permit_electrique_id');
    }
}
