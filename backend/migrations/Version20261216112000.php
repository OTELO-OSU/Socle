<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216112000 extends AbstractMigration
{
    private const VALEURS = [
        'Libre service' => 'libre_service',
        'Utilisateur encadrée' => 'utilisateur_encadre',
        'Utilisateur export' => 'utilisateur_export',
        'Personnel dédié' => 'personnel_dedie',
    ];

    public function getDescription(): string
    {
        return 'Convertit les libellés d’accessibilité en codes stables.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::VALEURS as $libelle => $code) {
            $this->addSql('UPDATE instrument SET accessibilite = ? WHERE accessibilite = ?', [$code, $libelle]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::VALEURS as $libelle => $code) {
            $this->addSql('UPDATE instrument SET accessibilite = ? WHERE accessibilite = ?', [$libelle, $code]);
        }
    }
}
