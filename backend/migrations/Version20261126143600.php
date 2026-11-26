<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126143600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Autorise les mêmes identifiants de plateforme sur des instances distantes différentes.";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_PLATEFORME_ID');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_PLATEFORME_ID ON plateforme_pseudo_id_mapping (plateforme_id)');
    }
}
