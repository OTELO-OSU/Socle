<?php

namespace App\Tests\Service;

use App\Entity\Plateforme;
use App\Entity\PlateformeTags;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class TagServicePlateformeTagsTest extends TestCase
{
    private function service(Plateforme $plateforme): TagService
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($plateforme);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(true);

        return $this->getMockBuilder(TagService::class)
            ->setConstructorArgs([
                $em,
                $this->createStub(HttpClientInterface::class),
                $this->createStub(ParameterBagInterface::class),
                $security,
                $this->createStub(TranslatorInterface::class),
            ])
            ->onlyMethods(['getTags'])
            ->getMock();
    }

    public function testFiltreLesTagsCentrauxSelonLesTagsDeLaPlateforme(): void
    {
        $plateforme = new Plateforme();
        $plateforme->addPlateformeTag(new PlateformeTags($plateforme, 2));
        $service = $this->service($plateforme);
        $service->expects(self::once())->method('getTags')->willReturn([
            ['id' => 1, 'nom' => 'Autre'],
            ['id' => 2, 'nom' => 'Associé'],
        ]);

        self::assertSame([['id' => 2, 'nom' => 'Associé']], $service->getPlateformeTags(42));
    }

    public function testPropageLIndisponibiliteDuServiceCentral(): void
    {
        $service = $this->service(new Plateforme());
        $service->expects(self::once())->method('getTags')->willThrowException(new ServiceUnavailableHttpException());

        $this->expectException(ServiceUnavailableHttpException::class);
        $service->getPlateformeTags(42);
    }
}
