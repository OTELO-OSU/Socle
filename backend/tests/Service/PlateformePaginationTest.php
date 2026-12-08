<?php

namespace App\Tests\Service;

use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Entity\PlateformeTags;
use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use App\Service\HarvesterService;
use App\Service\PlateformePseudoIdMappingService;
use App\Service\PlateformeService;
use App\Service\TagService;
use App\Service\UniteService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PlateformePaginationTest extends TestCase
{
    private function service(array $distantes, ?Plateforme $locale = null, array $instancesIndisponibles = [], ?QueryBuilder $query = null, ?TagService $tagService = null, bool $debug = false): PlateformeService
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn($locale ? [['plateforme_id' => 42]] : []);
        $query ??= $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'innerJoin', 'leftJoin', 'where', 'groupBy', 'orderBy'] as $method) {
            $query->method($method)->willReturnSelf();
        }
        $query->method('executeQuery')->willReturn($result);
        $connection = $this->createStub(Connection::class);
        $connection->method('createQueryBuilder')->willReturn($query);

        $plateformes = $this->createStub(EntityRepository::class);
        $plateformes->method('findBy')->willReturn($locale ? [$locale] : []);
        $associations = $this->createStub(EntityRepository::class);
        $associations->method('findBy')->willReturn([]);
        $utilisateurs = $this->createStub(UtilisateurRepository::class);
        $utilisateurs->method('findUserAyantAccesPlateforme')->willReturn([]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getRepository')->willReturnCallback(static fn(string $class) => match ($class) {
            Plateforme::class => $plateformes,
            PlateformeTags::class => $associations,
            Utilisateur::class => $utilisateurs,
        });

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new Utilisateur());
        $security->method('isGranted')->willReturn(true);
        if ($tagService === null) {
            $tagService = $this->createStub(TagService::class);
            $tagService->method('getTags')->willReturn([['id' => 1, 'nom' => 'Tag 1'], ['id' => 2, 'nom' => 'Tag 2']]);
            $tagService->method('getUtilisateurTags')->willReturn([]);
        }
        $unites = $this->createStub(UniteService::class);
        $unites->method('getUtilisateurUnites')->willReturn([]);
        $harvester = $this->createStub(HarvesterService::class);
        $harvester->method('getPlateformesMoissonnees')->willReturn([
            'plateformes' => $distantes,
            'instances_indisponibles' => $instancesIndisponibles,
        ]);
        $harvester->method('getUnitesDistantesPourExport')->willReturn([
            'unites' => [['host' => 'distant', 'id' => 7, 'nom' => 'Unité distante']],
            'instances_indisponibles' => [],
            'instances_anciennes' => [],
        ]);
        $pseudoIdMapping = $this->createStub(PlateformePseudoIdMappingService::class);

        return new PlateformeService($em, $tagService, $security, $this->createStub(TranslatorInterface::class), $unites, $this->createStub(HttpClientInterface::class), $harvester, $pseudoIdMapping, new ArrayAdapter(), $this->createStub(NormalizerInterface::class), $debug);
    }

    public function testIndisponibiliteDesTagsEstDistingueeDUneListeVide(): void
    {
        $tagsIndisponibles = $this->createStub(TagService::class);
        $tagsIndisponibles->method('getTags')->willThrowException(new ServiceUnavailableHttpException());
        $tagsVides = $this->createStub(TagService::class);
        $tagsVides->method('getTags')->willReturn([]);

        foreach ([$tagsIndisponibles, $tagsVides] as $tags) {
            $service = $this->service([], tagService: $tags);
            foreach (['getPlateformeParPage', 'getLocalPlateformeParPage'] as $methode) {
                $resultat = $service->$methode(1, null, null);
                self::assertSame($tags === $tagsVides, $resultat['tags_disponibles']);
                self::assertSame([], $resultat['filtres']);
                self::assertSame([], $resultat['plateformes']);
            }
        }
    }

    public function testUnitesExportablesIndependantesDesPlateformesVisibles(): void
    {
        $resultat = $this->service([])->getPlateformeParPage(1, null, null);

        self::assertSame([], $resultat['plateformes']);
        self::assertSame([['host' => 'distant', 'id' => 7, 'nom' => 'Unité distante']], $resultat['unites_distantes_export']);
    }

    public function testChronometrageNeModifiePasLeResultat(): void
    {
        $resultat = $this->service([], debug: true)->getPlateformeParPage(1, null, null);

        self::assertSame($this->service([])->getPlateformeParPage(1, null, null), $resultat);
    }

    public function testPaginationTrieLesDeuxSourcesAvantDecoupage(): void
    {
        $locale = new Plateforme();
        $historique = (new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Alpha');
        $locale->addPlateformeHistorique($historique);
        $distantes = [];
        for ($i = 21; $i >= 1; --$i) {
            $distantes[] = ['id' => $i, 'instance_host' => 'distant', 'tags_ids' => [1],
                'dernier_historique' => ['nom_officiel' => sprintf('Plateforme %02d', $i)]];
        }
        $service = $this->service($distantes, $locale);
        $page1 = $service->getPlateformeParPage(1, null, null);
        $page2 = $service->getPlateformeParPage(2, null, null);

        self::assertSame(22, $page1['total']);
        self::assertEquals(2, $page1['pages_total']);
        self::assertCount(20, $page1['plateformes']);
        self::assertSame($locale, $page1['plateformes'][0]);
        self::assertSame('Plateforme 19', $page1['plateformes'][19]['dernier_historique']['nom_officiel']);
        self::assertSame(['Plateforme 20', 'Plateforme 21'], array_column(array_column($page2['plateformes'], 'dernier_historique'), 'nom_officiel'));
        self::assertSame(21, $page1['filtres'][0]['nombre_plateformes']);
        self::assertSame([], $page1['instances_indisponibles']);
    }

    public function testTriAlphabetiqueParPseudoIdAlorsParNomIgnoreCasseEtAccents(): void
    {
        $locale = (new Plateforme())->setPseudoId('ZZZ');
        $locale->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Alpha'));
        $distantes = [
            ['id' => 1, 'instance_host' => 'a', 'tags_ids' => [1], 'pseudoId' => 'AAA',
                'dernier_historique' => ['nom_officiel' => 'Zulu']],
            ['id' => 2, 'instance_host' => 'a', 'tags_ids' => [1],
                'dernier_historique' => ['nom_officiel' => 'Éclair']],
            ['id' => 3, 'instance_host' => 'a', 'tags_ids' => [1],
                'dernier_historique' => ['nom_officiel' => 'beta']],
        ];
        $plateformes = $this->service($distantes, $locale)->getPlateformeParPage(1, null, null)['plateformes'];

        self::assertSame([1, $locale, 3, 2], array_map(static fn(Plateforme|array $p) => $p instanceof Plateforme ? $p : $p['id'], $plateformes));
    }

    public function testTriParDatesMixePlateformesLocalesEtDistantesEtTraiteLesDatesManquantesCommeLesPlusAnciennes(): void
    {
        $locale = new Plateforme();
        $locale->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Locale'));
        (new \ReflectionProperty(Plateforme::class, 'dateDerniereValidation'))->setValue($locale, new \DateTimeImmutable('2026-02-01T00:00:00Z'));
        (new \ReflectionProperty(Plateforme::class, 'dateDernierEnregistrement'))->setValue($locale, new \DateTimeImmutable('2026-02-01T00:00:00Z'));

        $distantes = [
            ['id' => 1, 'instance_host' => 'a', 'tags_ids' => [1], 'date_derniere_validation' => '2026-01-01T00:00:00Z',
                'date_dernier_enregistrement' => '2026-03-01T00:00:00Z', 'dernier_historique' => ['nom_officiel' => 'Ancienne']],
            ['id' => 2, 'instance_host' => 'a', 'tags_ids' => [1], 'date_derniere_validation' => '2026-03-01T01:00:00+01:00',
                'date_dernier_enregistrement' => '2026-01-01T00:00:00Z', 'dernier_historique' => ['nom_officiel' => 'Récente']],
            ['id' => 3, 'instance_host' => 'a', 'tags_ids' => [1], 'date_derniere_validation' => null,
                'dernier_historique' => ['nom_officiel' => 'Sans date']],
            ['id' => 4, 'instance_host' => 'a', 'tags_ids' => [1], 'date_derniere_validation' => 'invalide',
                'date_dernier_enregistrement' => 'invalide', 'dernier_historique' => ['nom_officiel' => 'Z sans date']],
        ];
        $service = $this->service($distantes, $locale);
        foreach ([
            'validation_asc' => [3, 4, 1, $locale, 2],
            'validation_desc' => [2, $locale, 1, 3, 4],
            'modification_asc' => [3, 4, 2, $locale, 1],
            'modification_desc' => [1, $locale, 2, 3, 4],
        ] as $tri => $attendu) {
            $plateformes = $service->getPlateformeParPage(1, null, null, $tri)['plateformes'];
            self::assertSame($attendu, array_map(static fn(Plateforme|array $p) => $p instanceof Plateforme ? $p : $p['id'], $plateformes), $tri);
        }
    }

    public function testDateLocaleManquanteEstPlusAncienneQuUneDateAvant1970(): void
    {
        $locale = new Plateforme();
        $locale->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Locale'));
        $distantes = [['id' => 1, 'instance_host' => 'a', 'tags_ids' => [1],
            'date_derniere_validation' => '1900-01-01T00:00:00Z', 'dernier_historique' => ['nom_officiel' => 'Distante']]];
        $service = $this->service($distantes, $locale);

        self::assertSame($locale, $service->getPlateformeParPage(1, null, null, 'validation_asc')['plateformes'][0]);
        self::assertSame($locale, $service->getPlateformeParPage(1, null, null, 'validation_desc')['plateformes'][1]);
    }

    public function testTriParDateAvantPaginationEtAvecFiltres(): void
    {
        $distantes = [];
        for ($i = 1; $i <= 21; ++$i) {
            $distantes[] = [
                'id' => $i, 'instance_host' => 'a', 'tags_ids' => [1],
                'date_derniere_validation' => sprintf('2026-01-%02dT00:00:00Z', $i),
                'dernier_historique' => ['nom_officiel' => sprintf('Plateforme %02d', $i)],
            ];
        }
        $service = $this->service($distantes);
        $page1 = $service->getPlateformeParPage(1, 'plateforme', [1], 'validation_desc');
        $page2 = $service->getPlateformeParPage(2, 'plateforme', [1], 'validation_desc');
        self::assertSame(21, $page1['total']);
        self::assertSame(range(21, 2), array_column($page1['plateformes'], 'id'));
        self::assertSame([1], array_column($page2['plateformes'], 'id'));
    }

    public function testTriInvalideEstRejete(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\BadRequestHttpException::class);
        $this->service([])->getPlateformeParPage(1, null, null, 'invalide');
    }

    public function testRechercheEtTagsSurLesMoissonnees(): void
    {
        $distantes = [
            ['id' => 1, 'instance_host' => 'a', 'tags_ids' => [1],
                'dernier_historique' => ['nom_officiel' => 'Étoile', 'forme_developpee_nom_officiel' => 'Laboratoire Marin',
                    'personnels' => [['responsable_technique' => true, 'utilisateur' => ['nom' => 'Dupont', 'email' => 'test@example.org']]]]],
            ['id' => 2, 'instance_host' => 'b', 'tags_ids' => [2], 'pseudoId' => 'XYZ',
                'dernier_historique' => ['nom_officiel' => 'Autre']],
        ];
        $service = $this->service($distantes);
        foreach (['éTOILE', 'marin', 'dupont', 'example.org'] as $search) {
            self::assertSame(1, $service->getPlateformeParPage(1, $search, [1])['total']);
            self::assertSame(0, $service->getPlateformeParPage(1, $search, [2])['total']);
        }
        self::assertSame(1, $service->getPlateformeParPage(1, 'xyz', [2])['total']);
        self::assertSame([1, 1], array_column($service->getPlateformeParPage(1, null, null)['filtres'], 'nombre_plateformes'));
    }

    public function testRechercheParNomCompletDesResponsablesMoissonnes(): void
    {
        $distantes = [
            ['id' => 1, 'instance_host' => 'a', 'tags_ids' => [1],
                'dernier_historique' => ['nom_officiel' => 'Une plateforme', 'personnels' => [
                    ['responsable_scientifique' => true, 'utilisateur' => ['prenom' => 'Alice', 'nom' => 'Martin']],
                    ['responsable_technique' => true, 'utilisateur' => ['prenom' => 'Émile', 'nom' => 'Dupont']],
                    ['responsable_technique' => false, 'responsable_scientifique' => false, 'utilisateur' => ['prenom' => 'Jean', 'nom' => 'Durand']],
                ]]],
        ];
        $service = $this->service($distantes);

        foreach (['alice', 'martin', 'Alice Martin', 'MARTIN ALICE', 'Émile Dupont', 'dupont émile'] as $search) {
            self::assertSame(1, $service->getPlateformeParPage(1, $search, null)['total'], $search);
        }
        self::assertSame(0, $service->getPlateformeParPage(1, 'Jean Durand', null)['total']);
        self::assertSame(0, $service->getPlateformeParPage(1, 'Alice Dupont', null)['total']);
    }

    public function testRechercheLocaleParNomCompletDesResponsables(): void
    {
        $query = $this->createMock(QueryBuilder::class);
        $query->expects(self::once())->method('andWhere')->with(self::callback(static function (string $sql): bool {
            return str_contains($sql, "COALESCE(u.prenom, '') || ' ' || COALESCE(u.nom, '')")
                && str_contains($sql, "COALESCE(u.nom, '') || ' ' || COALESCE(u.prenom, '')")
                && str_contains($sql, 'pp.responsable_scientifique = true')
                && str_contains($sql, 'pp.responsable_technique = true');
        }))->willReturnSelf();
        $query->expects(self::once())->method('setParameter')->with('search', '%Alice Martin%')->willReturnSelf();

        $this->service([], query: $query)->getPlateformeParPage(1, 'Alice Martin', null);
    }

    public function testListePartielleConserveLesPlateformesEtSignaleLesInstances(): void
    {
        $locale = new Plateforme();
        $locale->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Alpha'));
        $ayantAcces = [['id' => 9, 'prenom' => 'Alice', 'nom' => 'Distante', 'email' => 'alice@example.org']];
        $distantes = [['id' => 1, 'instance_host' => 'disponible', 'tags_ids' => [1], 'ayant_acces' => $ayantAcces,
            'dernier_historique' => ['nom_officiel' => 'Beta']]];
        $resultat = $this->service($distantes, $locale, ['indisponible'])->getPlateformeParPage(1, null, null);

        self::assertSame(2, $resultat['total']);
        self::assertSame($locale, $resultat['plateformes'][0]);
        self::assertSame('Beta', $resultat['plateformes'][1]['dernier_historique']['nom_officiel']);
        self::assertSame($ayantAcces, $resultat['plateformes'][1]['ayant_acces']);
        self::assertSame(['indisponible'], $resultat['instances_indisponibles']);
    }
}
