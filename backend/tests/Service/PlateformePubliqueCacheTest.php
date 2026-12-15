<?php

namespace App\Tests\Service;

use App\Entity\Harvester;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Service\HarvesterService;
use App\Service\PlateformePseudoIdMappingService;
use App\Service\PlateformeService;
use App\Service\TagService;
use App\Service\UniteService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PlateformePubliqueCacheTest extends KernelTestCase
{
    private function service(EntityManagerInterface $em, HttpClientInterface $client, ArrayAdapter $cache): PlateformeService
    {
        return new PlateformeService(
            $em,
            $this->createStub(TagService::class),
            $this->createStub(Security::class),
            $this->createStub(TranslatorInterface::class),
            $this->createStub(UniteService::class),
            $client,
            $this->createStub(HarvesterService::class),
            $this->createStub(PlateformePseudoIdMappingService::class),
            $cache,
            static::getContainer()->get(NormalizerInterface::class)
        );
    }

    public function testPlateformesInscriptionInclutBrouillonsSansAutresDonnees(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE plateforme (id INTEGER PRIMARY KEY, pseudo_id TEXT)');
        $connection->executeStatement('CREATE TABLE plateforme_historique (id INTEGER PRIMARY KEY, plateforme_id INTEGER, annee INTEGER, nom_officiel TEXT, brouillon BOOLEAN, description TEXT)');
        $connection->executeStatement("INSERT INTO plateforme VALUES (1, 'P1'), (2, NULL), (3, NULL)");
        $connection->executeStatement("INSERT INTO plateforme_historique VALUES
            (1, 1, 2025, 'Ancien nom', 0, 'description publique'),
            (2, 1, 2026, 'Brouillon récent', 1, 'information privée'),
            (3, 2, 2026, 'Plateforme validée', 0, 'description')");
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);

        $service = $this->service($em, new MockHttpClient(), new ArrayAdapter());

        self::assertSame([
            ['id' => 1, 'nom' => 'Brouillon récent', 'pseudoId' => 'P1'],
            ['id' => 2, 'nom' => 'Plateforme validée', 'pseudoId' => null],
        ], $service->getPlateformesInscription());
    }

    public function testPlateformePubliqueInclutLesBrouillons(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE plateforme (id INTEGER PRIMARY KEY, pseudo_id TEXT)');
        $connection->executeStatement('CREATE TABLE plateforme_historique (id INTEGER PRIMARY KEY, plateforme_id INTEGER, annee INTEGER, nom_officiel TEXT, brouillon BOOLEAN)');
        $connection->executeStatement('CREATE TABLE plateforme_historique_personnel (id INTEGER PRIMARY KEY, plateforme_historique_id INTEGER, utilisateur_id INTEGER)');
        $connection->executeStatement('CREATE TABLE utilisateur (id INTEGER PRIMARY KEY)');
        $connection->executeStatement("INSERT INTO plateforme VALUES (1, 'P1'), (2, 'P2')");
        $connection->executeStatement("INSERT INTO plateforme_historique VALUES (1, 1, 2026, 'Brouillon', 1), (2, 2, 2026, 'Validée', 0)");

        $brouillon = (new Plateforme())->setPseudoId('P1');
        (new \ReflectionProperty(Plateforme::class, 'id'))->setValue($brouillon, 1);
        $brouillon->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Brouillon')->setBrouillon(true));
        $validee = (new Plateforme())->setPseudoId('P2');
        (new \ReflectionProperty(Plateforme::class, 'id'))->setValue($validee, 2);
        $validee->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Validée')->setBrouillon(false));

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->with(['id' => [1, 2]])->willReturn([$brouillon, $validee]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getRepository')->willReturn($repository);
        $service = $this->service($em, new MockHttpClient(), new ArrayAdapter());

        $result = $service->getPlateformePublique(true);

        self::assertSame(['Brouillon', 'Validée'], array_column(array_column($result['plateformes'], 'dernier_historique'), 'nom_officiel'));
    }

    public function testCacheUneHeureEtOptionLocalesSeulement(): void
    {
        $locale = (new Plateforme())->setPseudoId('local');
        (new \ReflectionProperty(Plateforme::class, 'id'))->setValue($locale, 42);
        (new \ReflectionProperty(Plateforme::class, 'dateDerniereValidation'))->setValue($locale, new \DateTimeImmutable('2026-01-01T10:00:00+00:00'));
        $locale->addPlateformeHistorique((new PlateformeHistorique())->setAnnee(2026)->setNomOfficiel('Zulu'));

        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn([['plateforme_id' => 42]]);
        $query = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'innerJoin', 'leftJoin', 'where', 'andWhere', 'groupBy', 'orderBy'] as $method) {
            $query->method($method)->willReturnSelf();
        }
        $query->method('executeQuery')->willReturn($result);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly(2))->method('createQueryBuilder')->willReturn($query);
        $localRepository = $this->createMock(EntityRepository::class);
        $localRepository->expects(self::exactly(2))->method('findBy')->with(['id' => [42]])->willReturn([$locale]);
        $harvesterRepository = $this->createMock(EntityRepository::class);
        $harvesterRepository->expects(self::exactly(3))->method('findAll')->willReturn([
            (new Harvester())->setHost('example.org')->setClientId('client')->setClientSecret('secret'),
        ]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getRepository')->willReturnCallback(static fn(string $class) => match ($class) {
            Plateforme::class => $localRepository,
            Harvester::class => $harvesterRepository,
        });
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests) {
            ++$requests;
            return new MockResponse(json_encode([['id' => 1, 'dernier_historique' => ['nom_officiel' => 'Alpha']]], JSON_THROW_ON_ERROR));
        });
        $now = new \DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturnCallback(static function () use (&$now) { return $now; });
        $service = $this->service($em, $client, new ArrayAdapter(clock: $clock));
        $serializer = static::getContainer()->get(SerializerInterface::class);

        $locales = $service->getPlateformePublique(true);
        self::assertSame(
            json_decode($serializer->serialize(['plateformes' => [$locale]], 'json', ['groups' => ['plateforme:list:publique']]), true),
            json_decode($serializer->serialize($locales, 'json', ['groups' => ['plateforme:list:publique']]), true)
        );
        self::assertSame(0, $requests);
        $toutes = $service->getPlateformePublique();
        self::assertSame(['Alpha', 'Zulu'], array_column(array_column($toutes['plateformes'], 'dernier_historique'), 'nom_officiel'));
        self::assertSame('example.org', $toutes['plateformes'][0]['instance_host']);

        $locale->getLastHistorique()->setNomOfficiel('Modifiée');
        $now = $now->modify('+3599 seconds');
        self::assertSame($toutes, $service->getPlateformePublique());
        self::assertSame(1, $requests);
        $now = $now->modify('+1 second');
        self::assertSame('Modifiée', $service->getPlateformePublique(true)['plateformes'][0]['dernier_historique']['nom_officiel']);
        $service->getPlateformePublique();
        self::assertSame(2, $requests);
    }

    public function testInstanceIndisponibleEstRetentee(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn([]);
        $query = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'innerJoin', 'leftJoin', 'where', 'andWhere', 'groupBy', 'orderBy'] as $method) {
            $query->method($method)->willReturnSelf();
        }
        $query->method('executeQuery')->willReturn($result);
        $connection = $this->createStub(Connection::class);
        $connection->method('createQueryBuilder')->willReturn($query);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn([(new Harvester())->setHost('example.org')->setClientId('client')->setClientSecret('secret')]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getRepository')->willReturn($repository);
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests) {
            ++$requests;
            return $requests === 1
                ? new MockResponse('', ['http_code' => 503])
                : new MockResponse('[{"id":1,"dernier_historique":{"nom_officiel":"Alpha"}}]');
        });
        $service = $this->service($em, $client, new ArrayAdapter());

        self::assertSame([], $service->getPlateformePublique()['plateformes']);
        self::assertCount(1, $service->getPlateformePublique()['plateformes']);
        self::assertCount(1, $service->getPlateformePublique()['plateformes']);
        self::assertSame(2, $requests);
    }
}
