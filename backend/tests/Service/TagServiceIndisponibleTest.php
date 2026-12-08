<?php

namespace App\Tests\Service;

use App\Entity\Utilisateur;
use App\Entity\UtilisateurTags;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class TagServiceIndisponibleTest extends TestCase
{
    public function testLesTagsDeLUtilisateurRestentDisponiblesSansLeServiceCentral(): void
    {
        $httpClient = $this->createStub(HttpClientInterface::class);
        $httpClient->method('request')->willThrowException(new TransportException());
        $params = $this->createStub(ParameterBagInterface::class);
        $params->method('get')->willReturn('http://central.invalid/tags.json');
        $service = new TagService(
            $this->createStub(EntityManagerInterface::class),
            $httpClient,
            $params,
            $this->createStub(Security::class),
            $this->createStub(TranslatorInterface::class)
        );

        $utilisateur = new Utilisateur();
        $utilisateur->addUtilisateurTag(new UtilisateurTags($utilisateur, 7));

        self::assertSame([7], $service->getUtilisateurTags($utilisateur));
    }
}
