<?php

namespace App\Tests\Service;

use App\Entity\Harvester;
use App\Entity\Entite;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Security\Voter\PlateformeVoter;
use App\Service\ExcelService;
use App\Service\HarvesterService;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ExcelUniteDistanteTest extends TestCase
{
    private static function donneesPlateforme(int $id, ?string $pseudoId): array
    {
        return [
            'platform' => [
                'id' => $id,
                'pseudoId' => $pseudoId,
                'instrument_national' => false,
                'tags_ids' => [1],
                'dernier_historique' => [
                    'nom_officiel' => $id === 4 ? '=Plateforme' : "Plateforme $id",
                    'forme_developpee_nom_officiel' => '',
                    'ville_id' => null,
                    'laboratoire_operateur_id' => null,
                    'latitude' => 0,
                    'materiel_consommable' => null,
                    'contrat_entretien' => null,
                    'etude_prestation' => null,
                    'fluide_energie' => null,
                    'mission_frais_generaux' => null,
                    'determination_tarif_plateforme_id' => null,
                    'labellisation_qualite' => false,
                    'procedure_transparente_prestation_exterieure' => false,
                    'procedure_transparente_tous' => false,
                    'bges_realise' => false,
                ],
            ],
            'references' => [],
        ];
    }

    public function testExportAcheteursLocauxEtDistantsPourLesDeuxTemporalites(): void
    {
        $instruments = [
            ['id' => 1, 'futur' => false, 'nom' => 'Actuel', 'nombre' => 3, 'acheteur_id' => 7, 'accessibilite' => 'libre_service', 'operateur' => 'interne_osu', 'mutualise_site' => false, 'mutualise_umr_osu' => false, 'mutualise_autre_instrument' => false],
            ['id' => 2, 'futur' => true, 'nom' => 'Futur', 'nombre' => 7, 'acheteur_id' => 7, 'accessibilite' => 'libre_service', 'operateur' => 'interne_osu'],
            ['id' => 3, 'futur' => false, 'nom' => 'Sans acheteur', 'nombre' => 0, 'acheteur_id' => null, 'mutualise_site' => false, 'mutualise_umr_osu' => false, 'mutualise_autre_instrument' => false],
            ['id' => 4, 'futur' => true, 'nom' => 'Ancien'],
        ];
        $locale = self::donneesPlateforme(1, 'locale');
        $locale['platform']['dernier_historique']['instruments'] = $instruments;
        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('serialize')->willReturn(json_encode($locale['platform'], JSON_THROW_ON_ERROR));
        $entite = (new Entite())->setNom('Employeur local')->setAcronyme('EL');
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($entite);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $tags = $this->createStub(TagService::class);
        $tags->method('getTags')->willReturn([]);
        $service = new ExcelService(
            $em,
            $this->createStub(Security::class),
            $serializer,
            $this->createStub(TranslatorInterface::class),
            $this->createStub(HarvesterService::class),
            $tags,
        );
        $donneesLocales = $service->preparePlatformePourExport(new Plateforme());
        self::assertSame('EL - Employeur local', $donneesLocales['references']['entite'][7]);
        self::assertSame('Libre service', $donneesLocales['references']['accessibilites_instrument']['libre_service']);
        self::assertSame('Interne OSU', $donneesLocales['references']['operateurs_instrument']['interne_osu']);

        $distante = self::donneesPlateforme(2, 'distante');
        $distante['platform']['dernier_historique']['instruments'] = $instruments;
        $distante['references']['entite'][7] = 'Employeur distant';
        $distante['references']['accessibilites_instrument']['libre_service'] = 'Libellé distant';
        $distante['references']['operateurs_instrument']['interne_osu'] = 'Opérateur distant';

        $fichier = tempnam(sys_get_temp_dir(), 'excel-acheteur-');
        self::assertNotFalse($fichier);
        try {
            file_put_contents($fichier, $service->exportPlatformeArrayEnExcel([$donneesLocales, $distante]));
            $classeur = (new Xlsx())->load($fichier);
            foreach (['Equipements' => 'K', 'Prospectives_Equipements' => 'I'] as $nomFeuille => $colonne) {
                $feuille = $classeur->getSheetByName($nomFeuille);
                self::assertNotNull($feuille);
                self::assertSame('Acheteur', $feuille->getCell($colonne . '1')->getValue());
                self::assertSame('EL - Employeur local', $feuille->getCell($colonne . '2')->getValue());
                self::assertNull($feuille->getCell($colonne . '3')->getValue());
                self::assertSame('Employeur distant', $feuille->getCell($colonne . '4')->getValue());
                self::assertNull($feuille->getCell($colonne . '5')->getValue());
            }
            foreach (['Equipements' => 'L', 'Prospectives_Equipements' => 'J'] as $nomFeuille => $colonne) {
                $feuille = $classeur->getSheetByName($nomFeuille);
                self::assertSame('Accessibilité', $feuille->getCell($colonne . '1')->getValue());
                self::assertSame('Libre service', $feuille->getCell($colonne . '2')->getValue());
                self::assertNull($feuille->getCell($colonne . '3')->getValue());
                self::assertSame('Libellé distant', $feuille->getCell($colonne . '4')->getValue());
                self::assertNull($feuille->getCell($colonne . '5')->getValue());
            }
            foreach (['Equipements' => 'M', 'Prospectives_Equipements' => 'K'] as $nomFeuille => $colonne) {
                $feuille = $classeur->getSheetByName($nomFeuille);
                self::assertSame('Opérateur', $feuille->getCell($colonne . '1')->getValue());
                self::assertSame('Interne OSU', $feuille->getCell($colonne . '2')->getValue());
                self::assertNull($feuille->getCell($colonne . '3')->getValue());
                self::assertSame('Opérateur distant', $feuille->getCell($colonne . '4')->getValue());
                self::assertNull($feuille->getCell($colonne . '5')->getValue());
            }
            foreach (['Equipements' => ['N', 3, 0], 'Prospectives_Equipements' => ['L', 7, null]] as $nomFeuille => [$colonne, $nombre, $autreNombre]) {
                $feuille = $classeur->getSheetByName($nomFeuille);
                self::assertSame('Nombre', $feuille->getCell($colonne . '1')->getValue());
                self::assertSame($nombre, $feuille->getCell($colonne . '2')->getValue());
                self::assertSame($autreNombre, $feuille->getCell($colonne . '3')->getValue());
                self::assertSame($nombre, $feuille->getCell($colonne . '4')->getValue());
                self::assertSame($autreNombre, $feuille->getCell($colonne . '5')->getValue());
            }
            $classeur->disconnectWorksheets();
        } finally {
            unlink($fichier);
        }
    }

    public function testExportTrieLesPlateformesLocalesEtDistantesDansLesFeuilles(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new \App\Entity\Utilisateur());
        $security->method('isGranted')->willReturn(true);

        $locale = $this->createStub(Plateforme::class);
        $locale->method('getId')->willReturn(1);
        $locale->method('getLastHistorique')->willReturn($this->createStub(PlateformeHistorique::class));
        $plateformes = $this->createStub(EntityRepository::class);
        $plateformes->method('findAll')->willReturn([$locale]);
        $harvesters = $this->createStub(EntityRepository::class);
        $harvesters->method('findOneBy')->willReturn((new Harvester())->setClientId('source'));
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnMap([
            [Plateforme::class, $plateformes],
            [Harvester::class, $harvesters],
        ]);

        $harvester = $this->createStub(HarvesterService::class);
        $harvester->method('getToutesLesPlateformesHarvestePourExport')->willReturn([
            'distant.example.org' => [['id' => 2], ['id' => 3], ['id' => 4]],
        ]);
        $harvester->method('getPlateformeHarvesteExportDataSansPermission')->willReturnMap([
            [2, 'distant.example.org', self::donneesPlateforme(2, 'zeta')],
            [3, 'distant.example.org', self::donneesPlateforme(3, null)],
            [4, 'distant.example.org', self::donneesPlateforme(4, 'Alpha')],
        ]);
        $tags = $this->createStub(TagService::class);
        $tags->method('getTags')->willReturn([['id' => 1, 'nom' => 'Tag']]);
        $service = $this->getMockBuilder(ExcelService::class)
            ->setConstructorArgs([$em, $security, $this->createStub(SerializerInterface::class), $this->createStub(TranslatorInterface::class), $harvester, $tags])
            ->onlyMethods(['preparePlatformePourExport'])->getMock();
        $service->expects(self::once())->method('preparePlatformePourExport')->with($locale)->willReturn(self::donneesPlateforme(1, 'beta'));

        $fichier = tempnam(sys_get_temp_dir(), 'excel-test-');
        self::assertNotFalse($fichier);
        try {
            file_put_contents($fichier, $service->exportAllPlatformsToExcel());
            $classeur = (new Xlsx())->load($fichier);
            foreach (['Renseignements_Généraux', 'Tags'] as $nomFeuille) {
                $feuille = $classeur->getSheetByName($nomFeuille);
                self::assertNotNull($feuille);
                self::assertSame(
                    ['4 - source', '1 - locales', '2 - source', '3 - source'],
                    array_map(static fn(int $ligne) => $feuille->getCell("A$ligne")->getValue(), range(2, 5))
                );
            }
            $renseignements = $classeur->getSheetByName('Renseignements_Généraux');
            self::assertSame('=Plateforme', $renseignements->getCell('C2')->getValue());
            self::assertSame(DataType::TYPE_STRING, $renseignements->getCell('C2')->getDataType());
            self::assertNull($renseignements->getCell('D2')->getValue());
            self::assertSame(0, $classeur->getSheetByName('Appartenance')->getCell('H2')->getValue());
            $classeur->disconnectWorksheets();
        } finally {
            unlink($fichier);
        }
    }

    #[RunInSeparateProcess]
    public function testExportDeNombreusesPlateformesSousLaLimiteMemoire(): void
    {
        ini_set('memory_limit', '128M');
        $tags = $this->createStub(TagService::class);
        $tags->method('getTags')->willReturn([['id' => 1, 'nom' => 'Tag']]);
        $service = new ExcelService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(Security::class),
            $this->createStub(SerializerInterface::class),
            $this->createStub(TranslatorInterface::class),
            $this->createStub(HarvesterService::class),
            $tags,
        );
        $platforms = [];
        for ($i = 1; $i <= 1500; ++$i) {
            $platforms[] = self::donneesPlateforme($i, "TEST-$i");
        }

        self::assertStringStartsWith('PK', $service->exportPlatformeArrayEnExcel($platforms));
    }

    public function testExportUtiliseSeulementLInstanceEtLUniteSelectionnees(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(new \App\Entity\Utilisateur());
        $security->expects(self::once())->method('isGranted')
            ->with(PlateformeVoter::EXPORTER_ABSOLUMENT_TOUT, Plateforme::class)->willReturn(true);
        $harvester = $this->createMock(HarvesterService::class);
        $harvester->expects(self::once())->method('getToutesLesPlateformesHarvestePourExport')
            ->with(null, 7, 'distant.example.org')->willReturn(['distant.example.org' => [['id' => 42]]]);
        $data = ['platform' => ['id' => 42], 'references' => []];
        $harvester->expects(self::once())->method('getPlateformeHarvesteExportDataSansPermission')
            ->with(42, 'distant.example.org')->willReturn($data);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn((new Harvester())->setClientId('source'));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('getRepository')->with(Harvester::class)->willReturn($repository);
        $service = $this->getMockBuilder(ExcelService::class)
            ->setConstructorArgs([$em, $security, $this->createStub(SerializerInterface::class), $this->createStub(TranslatorInterface::class), $harvester, $this->createStub(TagService::class)])
            ->onlyMethods(['exportPlatformeArrayEnExcel'])->getMock();
        $service->expects(self::once())->method('exportPlatformeArrayEnExcel')
            ->with([['platform' => ['id' => 42], 'references' => [], 'export_id' => '42 - source']])
            ->willReturn('xlsx-content');

        self::assertSame('xlsx-content', $service->exportPlatformsByUnitRorToExcel(7, 'distant.example.org'));
    }
}
