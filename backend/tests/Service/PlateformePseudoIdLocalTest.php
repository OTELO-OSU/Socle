<?php

namespace App\Tests\Service;

use App\Entity\Plateforme;
use App\Entity\PlateformePseudoIdMapping;
use App\Repository\PlateformePseudoIdMappingRepository;
use App\Service\HarvesterService;
use App\Service\PlateformePseudoIdMappingService;
use App\Service\PlateformeService;
use App\Service\TagService;
use App\Service\UniteService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PlateformePseudoIdLocalTest extends TestCase
{
    private function service(EntityManagerInterface $em, PlateformePseudoIdMappingService $mappings): PlateformeService
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Plateforme non trouvée.');
        return new PlateformeService(
            $em,
            $this->createStub(TagService::class),
            $this->createStub(Security::class),
            $translator,
            $this->createStub(UniteService::class),
            $this->createStub(HttpClientInterface::class),
            $this->createStub(HarvesterService::class),
            $mappings,
            new ArrayAdapter(),
            $this->createStub(NormalizerInterface::class)
        );
    }

    public function testModificationEtSuppressionModifientLaPlateformeEtRetirentLesAnciensMappings(): void
    {
        $plateforme = (new Plateforme())->setPseudoId('Avant');
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($plateforme);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::exactly(2))->method('flush');
        $mappings = $this->createMock(PlateformePseudoIdMappingService::class);
        $mappings->expects(self::exactly(2))->method('removeLocalMappings')->with(42);
        $service = $this->service($em, $mappings);

        $service->updatePseudoIdForLocalPlateforme(42, 'Après');
        self::assertSame('Après', $plateforme->getPseudoId());
        $service->updatePseudoIdForLocalPlateforme(42, null);
        self::assertNull($plateforme->getPseudoId());
    }

    public function testPlateformeLocaleInexistanteSignaleeSansSauvegarde(): void
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::never())->method('flush');
        $mappings = $this->createMock(PlateformePseudoIdMappingService::class);
        $mappings->expects(self::never())->method('removeLocalMappings');

        $this->expectException(NotFoundHttpException::class);
        $this->service($em, $mappings)->updatePseudoIdForLocalPlateforme(42, null);
    }

    public function testSuppressionDesAnciensMappingsLocauxSansToucherAuxDistants(): void
    {
        $ancien = (new PlateformePseudoIdMapping())->setPlateformeId(42)->setPseudoIdMapped('Ancien');
        $repository = $this->createMock(PlateformePseudoIdMappingRepository::class);
        $repository->expects(self::once())->method('findBy')
            ->with(['plateformeId' => 42, 'instanceHost' => null])->willReturn([$ancien]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('remove')->with($ancien);
        $em->expects(self::never())->method('flush');

        (new PlateformePseudoIdMappingService($em, $repository, $this->createStub(TranslatorInterface::class)))
            ->removeLocalMappings(42);
    }

    public function testCreationEtModificationDunMappingDistant(): void
    {
        $mapping = null;
        $repository = $this->createMock(PlateformePseudoIdMappingRepository::class);
        $repository->expects(self::exactly(2))->method('findByPlateformeIdAndHost')
            ->with(42, 'distant')->willReturnCallback(static function () use (&$mapping) {
                return $mapping;
            });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::exactly(2))->method('persist');
        $em->expects(self::exactly(2))->method('flush');
        $service = new PlateformePseudoIdMappingService($em, $repository, $this->createStub(TranslatorInterface::class));

        $mapping = $service->createOrUpdateMapping(42, 'Avant', 'distant');
        self::assertSame('Avant', $mapping->getPseudoIdMapped());
        self::assertNotNull($mapping->getCreatedAt());
        self::assertSame($mapping, $service->createOrUpdateMapping(42, 'Après', 'distant'));
        self::assertSame('Après', $mapping->getPseudoIdMapped());
    }
}
