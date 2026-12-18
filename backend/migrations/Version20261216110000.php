<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute un acheteur facultatif aux instruments.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instrument ADD acheteur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE instrument ADD CONSTRAINT FK_INSTRUMENT_ACHETEUR FOREIGN KEY (acheteur_id) REFERENCES entite (id) NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_INSTRUMENT_ACHETEUR ON instrument (acheteur_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instrument DROP CONSTRAINT FK_INSTRUMENT_ACHETEUR');
        $this->addSql('DROP INDEX IDX_INSTRUMENT_ACHETEUR');
        $this->addSql('ALTER TABLE instrument DROP acheteur_id');
    }
}
