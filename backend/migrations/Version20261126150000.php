<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprime la date de dernière mise à jour des mappings de pseudo_id.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plateforme_pseudo_id_mapping DROP updated_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plateforme_pseudo_id_mapping ADD updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE plateforme_pseudo_id_mapping SET updated_at = created_at');
        $this->addSql('ALTER TABLE plateforme_pseudo_id_mapping ALTER updated_at SET NOT NULL');
    }
}
