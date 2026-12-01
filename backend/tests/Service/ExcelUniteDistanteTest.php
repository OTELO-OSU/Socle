<?php

namespace App\Tests\Service;

use App\Entity\Harvester;
use App\Entity\Plateforme;
use App\Security\Voter\PlateformeVoter;
use App\Service\ExcelService;
use App\Service\HarvesterService;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ExcelUniteDistanteTest extends TestCase
{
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
