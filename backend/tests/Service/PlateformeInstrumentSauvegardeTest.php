<?php

namespace App\Tests\Service;

use App\DTO\PlateformeHistoriqueDTO;
use App\Entity\Instrument;
use App\Entity\Parametre;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Service\PlateformeService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

class PlateformeInstrumentSauvegardeTest extends TestCase
{
    public function testLesIdentifiantsCreesSontReutilisesAuDeuxiemeEnregistrement(): void
    {
        $plateforme = new Plateforme();
        $historique = (new PlateformeHistorique())->setAnnee(2025);
        $plateforme->addPlateformeHistorique($historique);
        $annee = (new Parametre())->setValeur('2025');

        $plateformeRepository = $this->createStub(EntityRepository::class);
        $plateformeRepository->method('find')->willReturn($plateforme);
        $parametreRepository = $this->createStub(EntityRepository::class);
        $parametreRepository->method('findOneBy')->willReturn($annee);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn(string $class) => match ($class) {
                Plateforme::class => $plateformeRepository,
                Parametre::class => $parametreRepository,
            }
        );
        $em->method('flush')->willReturnCallback(static function () use ($historique): void {
            $id = 1;
            foreach ($historique->getInstruments() as $instrument) {
                if ($instrument->getId() === null) {
                    (new \ReflectionProperty(Instrument::class, 'id'))->setValue($instrument, $id);
                }
                ++$id;
            }
        });

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn(string $attribute) => $attribute === 'SAUVEGARDER');
        $service = (new \ReflectionClass(PlateformeService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PlateformeService::class, 'em'))->setValue($service, $em);
        (new \ReflectionProperty(PlateformeService::class, 'security'))->setValue($service, $security);

        $dto = new PlateformeHistoriqueDTO();
        $dto->id = 1;
        $dto->nom_officiel = 'Test';
        $dto->personnels = [];
        $dto->instruments = [
            [
                'id' => 'actuel-temporaire', 'futur' => false, 'nom' => 'Actuel', 'nombre' => 1,
                'marque' => null, 'modele' => null, 'cout' => null, 'valeur_remplacement' => null,
                'duree_utilisation' => null, 'source_financement' => [],
            ],
            [
                'id' => 'futur-temporaire', 'futur' => true, 'nom' => 'Futur', 'nombre' => 1,
                'marque' => null, 'modele' => null, 'cout' => null, 'operation_id' => null,
                'source_financement' => [],
            ],
        ];

        $ids = $service->sauvegarderPlateforme($dto, true);
        self::assertSame([
            ['id_client' => 'actuel-temporaire', 'id' => 1],
            ['id_client' => 'futur-temporaire', 'id' => 2],
        ], $ids);
        foreach ($dto->instruments as $index => &$instrument) {
            $instrument['id'] = $ids[$index]['id'];
        }
        unset($instrument);
        self::assertSame([], $service->sauvegarderPlateforme($dto, false));
        self::assertCount(2, $historique->getInstruments());
    }
}
