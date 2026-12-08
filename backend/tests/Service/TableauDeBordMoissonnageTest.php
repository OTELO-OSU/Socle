<?php

namespace App\Tests\Service;

use App\Entity\Harvester;
use App\Entity\Instrument;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Entity\PlateformeHistoriquePersonnel;
use App\Entity\PlateformeTags;
use App\Entity\TableauDeBord\TdbEnqueteReponse;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurMachine;
use App\Entity\UtilisateurTags;
use App\Service\HarvesterService;
use App\Service\TableauDeBordMoissonnageService;
use App\Service\TableauDeBordService;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

class TableauDeBordMoissonnageTest extends TestCase
{
    /** Réponse type de /api/hmt/tableau-de-bord : plateforme 1 (tag 1) et plateforme 2 (tag 2). */
    private function reponseDistante(): array
    {
        $plateforme = static fn(int $id, string $nom, int $tag): array => [
            'id' => $id, 'instance' => null, 'nom' => $nom, 'nomLong' => null, 'annee' => 2025, 'brouillon' => false,
            'unite' => 'GEO', 'uniteId' => 4, 'ville' => 'Rennes', 'instrumentNational' => false, 'remplissage' => 80.5,
            'tags' => ['Tag ' . $tag], 'reseaux' => ['Réseau R'], 'observatoires' => [], 'labellisations' => [['type' => 'Qualité', 'nom' => 'ISO 9001']],
            'utilisation' => ['equipeOperante' => 50, 'collaborationInterne' => 20, 'collaborationExterne' => 20, 'prestation' => 10],
            'tagsIds' => [$tag],
        ];

        return [
            'version' => 1,
            'annee' => null,
            'plateformesAnnees' => [
                ['id' => 1, 'tagsIds' => [1], 'annees' => [2025, 2024]],
                ['id' => 2, 'tagsIds' => [2], 'annees' => [2025, 2019]],
            ],
            'plateformes' => [$plateforme(1, 'Alpha', 1), $plateforme(2, 'Beta', 2)],
            'equipements' => [
                ['id' => 10, 'plateformeId' => 1, 'nom' => 'ICP-MS', 'marque' => 'Thermo', 'modele' => 'X', 'annee' => 2020, 'nombre' => 1, 'cout' => 250000, 'financeurs' => ['CNRS'], 'modeAcces' => null, 'critique' => true, 'origine' => null, 'cper' => null],
                ['id' => 11, 'plateformeId' => 2, 'nom' => 'MEB', 'marque' => null, 'modele' => null, 'annee' => null, 'nombre' => 1, 'cout' => null, 'financeurs' => [], 'modeAcces' => null, 'critique' => null, 'origine' => null, 'cper' => null],
            ],
            'personnels' => [
                // Une instance malveillante ou mal configurée qui enverrait genre et âge : ils doivent être ignorés
                ['personne' => 7, 'plateformeId' => 1, 'etp' => 0.5, 'statut' => 'Titulaire', 'corps' => 'IR', 'bap' => 'C', 'emploiType' => null, 'employeur' => 'CNRS', 'unite' => 'GEO', 'genre' => 'F', 'age' => 41],
                ['personne' => 8, 'plateformeId' => 2, 'etp' => 1, 'statut' => 'Titulaire', 'corps' => 'IE', 'bap' => 'B', 'emploiType' => null, 'employeur' => 'UR', 'unite' => 'GEO', 'genre' => null, 'age' => null],
            ],
            'enquetes' => [
                ['enquete' => 'Enquête 2025', 'reponse' => 'r1', 'laboratoire' => 'GEO', 'equipe' => null, 'profil' => null, 'statut' => null, 'observatoire' => null, 'plateformeId' => 1, 'plateforme' => 'Alpha', 'typeUtilisateur' => 'Interne', 'commentaire' => null],
                ['enquete' => 'Enquête 2025', 'reponse' => 'r2', 'laboratoire' => 'GEO', 'equipe' => null, 'profil' => null, 'statut' => null, 'observatoire' => null, 'plateformeId' => 2, 'plateforme' => 'Beta', 'typeUtilisateur' => 'Externe', 'commentaire' => null],
            ],
        ];
    }

    private function utilisateurAvecTag(int $tag): Utilisateur
    {
        $user = new Utilisateur();
        $user->addUtilisateurTag(new UtilisateurTags($user, $tag));

        return $user;
    }

    /** @param Harvester[] $harvesters */
    private function service(array $harvesters, MockHttpClient $client, Utilisateur $user, ?ArrayAdapter $cache = null, bool $http = false): TableauDeBordMoissonnageService
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn($harvesters);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $harvesterService = new HarvesterService($em, new MockHttpClient(), $security, $this->createStub(\App\Service\PlateformeService::class), $this->createStub(TranslatorInterface::class), new ArrayAdapter());

        return new TableauDeBordMoissonnageService($em, $client, $cache ?? new ArrayAdapter(), $harvesterService, new NullLogger(), $http);
    }

    private function harvester(string $host): Harvester
    {
        return (new Harvester())->setHost($host)->setClientId('client')->setClientSecret('secret');
    }

    public function testNeGardeQueLesPlateformesAutoriseesEtPrefixeLesIdentifiants(): void
    {
        $requetes = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requetes) {
            $requetes[] = $url;
            self::assertContains('Authorization: Basic ' . base64_encode('client:secret'), $options['headers']);

            return new MockResponse(json_encode($this->reponseDistante(), JSON_THROW_ON_ERROR));
        });

        $resultat = $this->service([$this->harvester('osu.example.org')], $client, $this->utilisateurAvecTag(1))->getDonnees(null);

        self::assertSame(['https://osu.example.org/api/hmt/tableau-de-bord'], $requetes);
        self::assertSame([['host' => 'osu.example.org', 'statut' => 'ok', 'plateformes' => 1]], $resultat['instances']);
        self::assertSame(['osu.example.org#1'], array_column($resultat['plateformes'], 'id'));
        self::assertSame('osu.example.org', $resultat['plateformes'][0]['instance']);
        self::assertNull($resultat['plateformes'][0]['uniteId'], 'un identifiant d\'unité distant n\'a pas de sens localement');
        self::assertArrayNotHasKey('tagsIds', $resultat['plateformes'][0]);
        self::assertSame(['osu.example.org#10'], array_column($resultat['equipements'], 'id'));
        self::assertSame(['osu.example.org#1'], array_column($resultat['equipements'], 'plateformeId'));
        self::assertSame(['osu.example.org#7'], array_column($resultat['personnels'], 'personne'));
        self::assertNull($resultat['personnels'][0]['genre']);
        self::assertNull($resultat['personnels'][0]['age']);
        self::assertSame(['osu.example.org#r1'], array_column($resultat['enquetes'], 'reponse'));
        // 2019 n'appartient qu'à la plateforme 2, que l'utilisateur ne voit pas
        self::assertSame([2025, 2024], $resultat['annees']);
    }

    public function testHttpNonChiffreSeulementSurDemande(): void
    {
        $urls = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$urls) {
            $urls[] = $url;

            return new MockResponse(json_encode($this->reponseDistante(), JSON_THROW_ON_ERROR));
        });

        $this->service([$this->harvester('host.docker.internal:49210')], $client, $this->utilisateurAvecTag(1), null, true)->getDonnees(2025);

        self::assertSame(['http://host.docker.internal:49210/api/hmt/tableau-de-bord?annee=2025'], $urls);
    }

    public function testLaDirectionVoitToutesLesPlateformesMoissonnees(): void
    {
        $client = new MockHttpClient(fn() => new MockResponse(json_encode($this->reponseDistante(), JSON_THROW_ON_ERROR)));
        $direction = (new Utilisateur())->setRoles(['ROLE_DIR_OSU']);

        $resultat = $this->service([$this->harvester('osu.example.org')], $client, $direction)->getDonnees(2025);

        self::assertCount(2, $resultat['plateformes']);
        self::assertCount(2, $resultat['personnels']);
        self::assertSame([2025, 2024, 2019], $resultat['annees']);
    }

    public function testInstancesAnciennesIndisponiblesEtInvalidesNeBloquentPasLesAutres(): void
    {
        $client = new MockHttpClient(function (string $method, string $url) {
            return match (parse_url($url, PHP_URL_HOST)) {
                'ancienne.example.org' => new MockResponse('', ['http_code' => 404]),
                'erreur.example.org' => new MockResponse('', ['http_code' => 500]),
                'version.example.org' => new MockResponse(json_encode(['version' => 99] + $this->reponseDistante(), JSON_THROW_ON_ERROR)),
                'json.example.org' => new MockResponse('<html>'),
                'type.example.org' => new MockResponse(json_encode(['personnels' => [['personne' => 'x', 'plateformeId' => 1]]] + $this->reponseDistante(), JSON_THROW_ON_ERROR)),
                'hors-ligne.example.org' => throw new TransportException('Connexion impossible'),
                default => new MockResponse(json_encode($this->reponseDistante(), JSON_THROW_ON_ERROR)),
            };
        });
        $hosts = ['ancienne.example.org', 'erreur.example.org', 'version.example.org', 'json.example.org', 'type.example.org', 'hors-ligne.example.org', 'ok.example.org'];

        $resultat = $this->service(array_map($this->harvester(...), $hosts), $client, $this->utilisateurAvecTag(1))->getDonnees(null);

        self::assertSame([
            'ancienne.example.org' => 'ancienne',
            'erreur.example.org' => 'indisponible',
            'version.example.org' => 'indisponible',
            'json.example.org' => 'indisponible',
            'type.example.org' => 'indisponible',
            'hors-ligne.example.org' => 'indisponible',
            'ok.example.org' => 'ok',
        ], array_column($resultat['instances'], 'statut', 'host'));
        self::assertSame(['ok.example.org#1'], array_column($resultat['plateformes'], 'id'));
    }

    public function testCacheParInstanceEtParAnneeDroitsReevaluesAChaqueAppel(): void
    {
        $requetes = 0;
        $client = new MockHttpClient(function () use (&$requetes) {
            ++$requetes;

            return new MockResponse(json_encode($this->reponseDistante(), JSON_THROW_ON_ERROR));
        });
        $user = $this->utilisateurAvecTag(1);
        $service = $this->service([$this->harvester('osu.example.org')], $client, $user, new ArrayAdapter());

        self::assertSame(['osu.example.org#1'], array_column($service->getDonnees(null)['plateformes'], 'id'));
        $user->addUtilisateurTag(new UtilisateurTags($user, 2));
        self::assertSame(['osu.example.org#1', 'osu.example.org#2'], array_column($service->getDonnees(null)['plateformes'], 'id'));
        self::assertSame(1, $requetes, 'la deuxième lecture vient du cache');
        $service->getDonnees(2024);
        self::assertSame(2, $requetes, 'une autre année est une autre entrée de cache');
    }

    public function testInstanceIndisponibleNEstPasMiseEnCache(): void
    {
        $requetes = 0;
        $client = new MockHttpClient(function () use (&$requetes) {
            ++$requetes;

            return $requetes === 1 ? new MockResponse('', ['http_code' => 503]) : new MockResponse(json_encode($this->reponseDistante(), JSON_THROW_ON_ERROR));
        });
        $service = $this->service([$this->harvester('osu.example.org')], $client, $this->utilisateurAvecTag(1), new ArrayAdapter());

        self::assertSame('indisponible', $service->getDonnees(null)['instances'][0]['statut']);
        self::assertSame('ok', $service->getDonnees(null)['instances'][0]['statut']);
        self::assertSame(2, $requetes);
    }

    public function testSansInterrogationLesInstancesSontSeulementListees(): void
    {
        $client = new MockHttpClient(static fn() => throw new \LogicException('aucune requête attendue'));

        $resultat = $this->service([$this->harvester('osu.example.org')], $client, $this->utilisateurAvecTag(1))->getDonnees(null, false);

        self::assertSame([['host' => 'osu.example.org', 'statut' => 'exclue', 'plateformes' => 0]], $resultat['instances']);
        self::assertSame([], $resultat['plateformes']);
    }

    /** Côté instance moissonnée : périmètre du compte machine, sans genre ni âge ni enquêtes non rattachées. */
    public function testDonneesPourMachine(): void
    {
        $alpha = $this->plateforme(1, 'Alpha', 1);
        $beta = $this->plateforme(2, 'Beta', 2);
        $personnel = (new Utilisateur())->setNom('Martin')->setPrenom('Claire');
        (new \ReflectionProperty(Utilisateur::class, 'id'))->setValue($personnel, 42);
        $alpha->getLastHistorique()->addPlateformeHistoriquePersonnel((new PlateformeHistoriquePersonnel())->setUtilisateur($personnel)->setQuotite(50));
        $alpha->getLastHistorique()->addInstrument((new Instrument())->setNom('ICP-MS')->setCout(250.0)->setFutur(false));
        $alpha->getLastHistorique()->addInstrument((new Instrument())->setNom('Futur')->setFutur(true));

        $machineUser = $this->utilisateurAvecTag(1);
        $machine = (new UtilisateurMachine())->setUtilisateur($machineUser);

        $repositories = [
            UtilisateurMachine::class => $this->repository(findOneBy: $machine),
            PlateformeTags::class => $this->repository(findBy: [$alpha->getPlateformeTags()->first()]),
            TdbEnqueteReponse::class => $this->repository(findAll: [
                (new TdbEnqueteReponse('E', 'r1'))->setPlateforme($alpha),
                (new TdbEnqueteReponse('E', 'r2'))->setPlateforme($beta),
                new TdbEnqueteReponse('E', 'r3'),
            ]),
        ];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(fn(string $classe) => $repositories[$classe] ?? $this->repository());
        $tags = $this->createStub(TagService::class);
        $tags->method('getTags')->willReturn([['id' => 1, 'nom' => 'Géochimie']]);
        $harvesterService = new HarvesterService($em, new MockHttpClient(), $this->createStub(Security::class), $this->createStub(\App\Service\PlateformeService::class), $this->createStub(TranslatorInterface::class), new ArrayAdapter());
        $service = new TableauDeBordService($em, $this->createStub(Security::class), $tags, $harvesterService, $this->createStub(TableauDeBordMoissonnageService::class));

        $donnees = $service->getDonneesPourMachine('client', 'secret');

        self::assertSame(TableauDeBordService::VERSION_MOISSONNAGE, $donnees['version']);
        self::assertSame([['id' => 1, 'tagsIds' => [1], 'annees' => [2025]]], $donnees['plateformesAnnees']);
        self::assertSame(['Alpha'], array_column($donnees['plateformes'], 'nom'));
        self::assertSame([1], $donnees['plateformes'][0]['tagsIds']);
        self::assertSame(['Géochimie'], $donnees['plateformes'][0]['tags']);
        self::assertSame(['ICP-MS'], array_column($donnees['equipements'], 'nom'));
        self::assertEqualsWithDelta(250000, $donnees['equipements'][0]['cout'], 0.01);
        self::assertSame(42, $donnees['personnels'][0]['personne']);
        self::assertNull($donnees['personnels'][0]['genre']);
        self::assertStringNotContainsString('Martin', json_encode($donnees, JSON_THROW_ON_ERROR), 'aucun nom de personne');
        self::assertSame(['r1'], array_column($donnees['enquetes'], 'reponse'));
    }

    private function plateforme(int $id, string $nom, int $tag): Plateforme
    {
        $plateforme = new Plateforme();
        (new \ReflectionProperty(Plateforme::class, 'id'))->setValue($plateforme, $id);
        $plateforme->addPlateformeHistorique((new PlateformeHistorique())->setNomOfficiel($nom)->setAnnee(2025)->setBrouillon(false));
        $plateforme->addPlateformeTag(new PlateformeTags($plateforme, $tag));

        return $plateforme;
    }

    private function repository(mixed $findOneBy = null, array $findBy = [], array $findAll = []): EntityRepository
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($findOneBy);
        $repository->method('findBy')->willReturn($findBy);
        $repository->method('findAll')->willReturn($findAll);

        return $repository;
    }
}
