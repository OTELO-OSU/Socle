<?php

namespace App\Tests\Controller;

use App\Controller\AgentController;
use App\Entity\Utilisateur;
use App\Service\AgentService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Contracts\Translation\TranslatorInterface;

class AgentDatesContratControllerTest extends TestCase
{
    public function testModificationTransmetEtRetourneLesDatesSansEffacerLesChampsOmis(): void
    {
        $user = (new Utilisateur())
            ->setDateDebutContrat(new \DateTimeImmutable('2024-01-15'))
            ->setDateFinContrat(new \DateTimeImmutable('2024-01-15'));
        $datesRecues = [];
        $service = $this->createMock(AgentService::class);
        $service->expects(self::exactly(2))->method('modificationUtilisateur')
            ->willReturnCallback(static function (...$arguments) use (&$datesRecues, $user): Utilisateur {
                $datesRecues[] = end($arguments);
                return $user;
            });
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new DateTimeNormalizer(), new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))], [new \Symfony\Component\Serializer\Encoder\JsonEncoder()]);
        $controller = new AgentController($service, $this->createStub(TranslatorInterface::class), $serializer);
        $container = new Container();
        $container->set('serializer', $serializer);
        $controller->setContainer($container);
        $payload = [
            'utilisateur_id' => 1, 'nom' => 'Nom', 'prenom' => 'Prénom', 'email' => 'agent@example.test',
            'employeur_id' => 1, 'unite_id' => 2, 'type_contrat_id' => 3,
        ];

        foreach ([
            ['date_debut_contrat' => '2024-01-15', 'date_fin_contrat' => null],
            [],
        ] as $dates) {
            $request = Request::create('/api/agent', 'PUT', content: json_encode($payload + $dates, JSON_THROW_ON_ERROR));
            $response = $controller->modifierAgent($request);
            self::assertSame(200, $response->getStatusCode());
            $data = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('2024-01-15', $data['utilisateur']['date_debut_contrat']);
            self::assertSame('2024-01-15', $data['utilisateur']['date_fin_contrat']);
        }
        self::assertSame([
            ['date_debut_contrat' => '2024-01-15', 'date_fin_contrat' => null],
            [],
        ], $datesRecues);
    }
}
