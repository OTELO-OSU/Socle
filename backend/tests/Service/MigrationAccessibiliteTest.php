<?php

namespace App\Tests\Service;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261216112000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../../migrations/Version20261216112000.php';

class MigrationAccessibiliteTest extends TestCase
{
    public function testConversionEtRetourEnArriere(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE instrument (id INTEGER PRIMARY KEY, accessibilite VARCHAR(255) DEFAULT NULL)');
        $valeurs = ['Libre service', 'Utilisateur encadrée', 'Utilisateur export', 'Personnel dédié', null, 'Autre'];
        foreach ($valeurs as $valeur) {
            $connection->insert('instrument', ['accessibilite' => $valeur]);
        }

        $migration = new Version20261216112000($connection, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
        self::assertSame(
            ['libre_service', 'utilisateur_encadre', 'utilisateur_export', 'personnel_dedie', null, 'Autre'],
            $connection->fetchFirstColumn('SELECT accessibilite FROM instrument ORDER BY id')
        );

        $migration = new Version20261216112000($connection, new NullLogger());
        $migration->down(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
        self::assertSame($valeurs, $connection->fetchFirstColumn('SELECT accessibilite FROM instrument ORDER BY id'));
    }
}
