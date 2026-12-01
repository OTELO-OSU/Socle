<?php

namespace App\Tests\Controller;

use App\Controller\AdminController;
use App\Entity\Plateforme;
use App\Entity\PlateformePseudoIdMapping;
use App\Service\AdminService;
use App\Service\PlateformePseudoIdMappingService;
use App\Service\PlateformeService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminPseudoIdTest extends TestCase
{
    private function controller(PlateformeService $plateformes, PlateformePseudoIdMappingService $mappings): AdminController
    {
        $controller = new AdminController(
            $this->createStub(AdminService::class),
            $plateformes,
            $mappings,
            $this->createStub(TranslatorInterface::class)
        );
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $controller->setContainer($container);
        return $controller;
    }

    public function testModificationEtSuppressionLocalesNeCreentPasDeMapping(): void
    {
        $plateformes = $this->createMock(PlateformeService::class);
        $plateformes->expects(self::exactly(2))->method('updatePseudoIdForLocalPlateforme')
            ->willReturnCallback(static function (int $id, ?string $pseudoId): void {
                self::assertSame(42, $id);
                static $values = ['Nouveau', null];
                self::assertSame(array_shift($values), $pseudoId);
            });
        $mappings = $this->createMock(PlateformePseudoIdMappingService::class);
        $mappings->expects(self::never())->method('createOrUpdateMapping');
        $mappings->expects(self::never())->method('deleteMapping');
        $controller = $this->controller($plateformes, $mappings);

        $request = Request::create('/', 'POST', content: json_encode(['plateformeId' => 42, 'pseudoId' => 'Nouveau']));
        $response = $controller->createOrUpdatePseudoIdMapping($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertArrayNotHasKey('updatedAt', json_decode($response->getContent(), true));
        self::assertSame(200, $controller->deletePseudoIdMapping(42, Request::create('/'))->getStatusCode());
    }

    public function testMappingDistantEstCreeEtSupprimeSansModifierLaPlateformeLocale(): void
    {
        $plateformes = $this->createMock(PlateformeService::class);
        $plateformes->expects(self::never())->method('updatePseudoIdForLocalPlateforme');
        $mapping = (new PlateformePseudoIdMapping())
            ->setPlateformeId(42)->setInstanceHost('distant')->setPseudoIdMapped('Distant');
        $mappings = $this->createMock(PlateformePseudoIdMappingService::class);
        $mappings->expects(self::once())->method('createOrUpdateMapping')->with(42, 'Distant', 'distant')->willReturn($mapping);
        $mappings->expects(self::once())->method('deleteMapping')->with(42, 'distant');
        $controller = $this->controller($plateformes, $mappings);

        $request = Request::create('/', 'POST', content: json_encode(['plateformeId' => 42, 'pseudoId' => 'Distant', 'instanceHost' => 'distant']));
        $response = $controller->createOrUpdatePseudoIdMapping($request);
        self::assertSame(201, $response->getStatusCode());
        self::assertArrayNotHasKey('updatedAt', json_decode($response->getContent(), true));
        self::assertSame(200, $controller->deletePseudoIdMapping(42, Request::create('/?instanceHost=distant'))->getStatusCode());
    }

    public function testListeUtiliseLePseudoIdLocalEtIgnoreLesAnciensMappingsLocaux(): void
    {
        $plateforme = (new Plateforme())->setPseudoId('Valeur locale');
        $plateformes = $this->createStub(PlateformeService::class);
        $plateformes->method('getLocalPlateformesAvecPseudoId')->willReturn([$plateforme]);
        $ancien = (new PlateformePseudoIdMapping())->setPlateformeId(42)->setPseudoIdMapped('Ancienne valeur');
        $distant = (new PlateformePseudoIdMapping())->setPlateformeId(42)->setInstanceHost('distant')->setPseudoIdMapped('Valeur distante');
        $mappings = $this->createStub(PlateformePseudoIdMappingService::class);
        $mappings->method('getAllMappings')->willReturn([$ancien, $distant]);

        $response = $this->controller($plateformes, $mappings)->getAllPseudoIdMappings();
        $data = json_decode($response->getContent(), true);
        self::assertCount(2, $data);
        self::assertSame('Valeur locale', $data[0]['pseudoIdMapped']);
        self::assertNull($data[0]['instanceHost']);
        self::assertArrayNotHasKey('updatedAt', $data[0]);
        self::assertSame('Valeur distante', $data[1]['pseudoIdMapped']);
        self::assertSame('distant', $data[1]['instanceHost']);
        self::assertArrayNotHasKey('updatedAt', $data[1]);
    }

    public function testLectureDistinguePlateformeLocaleEtDistanteDeMemeId(): void
    {
        $plateformes = $this->createMock(PlateformeService::class);
        $plateformes->expects(self::once())->method('getLocalPlateforme')->with(42)
            ->willReturn((new Plateforme())->setPseudoId('Local'));
        $mapping = (new PlateformePseudoIdMapping())->setPlateformeId(42)->setInstanceHost('distant')->setPseudoIdMapped('Distant');
        $mappings = $this->createMock(PlateformePseudoIdMappingService::class);
        $mappings->expects(self::once())->method('getMapping')->with(42, 'distant')->willReturn($mapping);
        $controller = $this->controller($plateformes, $mappings);

        $local = json_decode($controller->getPseudoIdMapping(42, Request::create('/'))->getContent(), true);
        $distant = json_decode($controller->getPseudoIdMapping(42, Request::create('/?instanceHost=distant'))->getContent(), true);
        self::assertSame('Local', $local['pseudoIdMapped']);
        self::assertSame('Distant', $distant['pseudoIdMapped']);
        self::assertArrayNotHasKey('updatedAt', $local);
        self::assertArrayNotHasKey('updatedAt', $distant);
    }
}
