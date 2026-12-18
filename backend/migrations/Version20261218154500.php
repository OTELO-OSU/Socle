<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218154500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remplace le code d’accessibilité utilisateur_export par utilisateur_expert.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE instrument SET accessibilite = 'utilisateur_expert' WHERE accessibilite = 'utilisateur_export'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE instrument SET accessibilite = 'utilisateur_export' WHERE accessibilite = 'utilisateur_expert'");
    }
}
