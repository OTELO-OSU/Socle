<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les dates facultatives de contrat aux utilisateurs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD date_debut_contrat DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD date_fin_contrat DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP date_debut_contrat');
        $this->addSql('ALTER TABLE utilisateur DROP date_fin_contrat');
    }
}
