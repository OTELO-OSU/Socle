<?php

namespace App\Tests\Service;

use App\Service\TableauDeBordImportService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;

class TableauDeBordImportTest extends TestCase
{
    private function service(): TableauDeBordImportService
    {
        return new TableauDeBordImportService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(Security::class),
            new NullLogger(),
        );
    }

    public function testNormaliseLesEntetesEtLesSynonymes(): void
    {
        $s = $this->service();
        $this->assertSame('annee_naissance', $s->normaliserEntete("\u{FEFF}Année de naissance"));
        $this->assertSame('observatoire', $s->normaliserEntete('Quel est votre Observatoire ?'));
        $this->assertSame('plateforme', $s->normaliserEntete('Plateforme/Plateau/Pole'));
        $this->assertSame('critique', $s->normaliserEntete('Équipement critique(oui/non)'));
        $this->assertSame('id_reponse', $s->normaliserEntete('ID de la réponse'));
    }

    public function testChaqueTypeAUnModeleDeColonnes(): void
    {
        foreach (TableauDeBordImportService::TYPES as $type) {
            $this->assertNotEmpty(TableauDeBordImportService::COLONNES[$type]);
        }
    }
}
