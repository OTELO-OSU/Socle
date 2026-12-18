<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute un opérateur facultatif aux instruments.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instrument ADD operateur VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instrument DROP operateur');
    }
}
