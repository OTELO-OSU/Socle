<?php

namespace App\Tests\Controller;

use App\Service\PlateformeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PlateformePubliqueControllerTest extends WebTestCase
{
    public function testPlateformesPourInscription(): void
    {
        $client = static::createClient();
        $plateformes = $this->createMock(PlateformeService::class);
        $plateformes->expects(self::once())->method('getPlateformesInscription')
            ->willReturn([['id' => 42, 'nom' => 'Brouillon', 'pseudoId' => null]]);
        static::getContainer()->set(PlateformeService::class, $plateformes);

        $client->request('GET', '/api/plateforme/inscription');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['plateformes' => [['id' => 42, 'nom' => 'Brouillon', 'pseudoId' => null]]],
            json_decode($client->getResponse()->getContent(), true)
        );
    }

    public static function parametresLocaux(): iterable
    {
        yield 'absent' => ['', false];
        yield 'true' => ['?local=true', true];
        yield '1' => ['?local=1', true];
        yield 'false' => ['?local=false', false];
        yield '0' => ['?local=0', false];
    }

    #[DataProvider('parametresLocaux')]
    public function testParametreLocal(string $query, bool $local): void
    {
        $client = static::createClient();
        $plateformes = $this->createMock(PlateformeService::class);
        $plateformes->expects(self::once())->method('getPlateformePublique')
            ->with($local)->willReturn(['plateformes' => [['id' => 42]]]);
        static::getContainer()->set(PlateformeService::class, $plateformes);

        $client->request('GET', '/api/plateforme/publique' . $query);

        self::assertResponseIsSuccessful();
        self::assertSame(['plateformes' => [['id' => 42]]], json_decode($client->getResponse()->getContent(), true));
    }

    #[DataProvider('parametresInvalides')]
    public function testParametreLocalInvalideRetourne400(string $query): void
    {
        $client = static::createClient();
        $plateformes = $this->createMock(PlateformeService::class);
        $plateformes->expects(self::never())->method('getPlateformePublique');
        static::getContainer()->set(PlateformeService::class, $plateformes);

        $client->request('GET', '/api/plateforme/publique' . $query);

        self::assertResponseStatusCodeSame(400);
    }

    public static function parametresInvalides(): iterable
    {
        yield 'valeur invalide' => ['?local=invalide'];
        yield 'tableau' => ['?local[]=true'];
    }
}
