<?php

namespace App\Tests\Service;

use App\Entity\Entite;
use App\Entity\TypeContrat;
use App\Entity\Utilisateur;
use App\Service\AgentService;
use App\Service\MailerService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Contracts\Translation\TranslatorInterface;

class AgentDatesContratTest extends TestCase
{
    private function service(Utilisateur $utilisateur): AgentService
    {
        $utilisateurs = $this->createStub(EntityRepository::class);
        $utilisateurs->method('find')->willReturn($utilisateur);
        $employeur = (new Entite())->setEmployeur(true);
        $unite = (new Entite())->setLaboratoire(true);
        $entites = $this->createStub(EntityRepository::class);
        $entites->method('find')->willReturnCallback(static fn(int $id) => $id === 1 ? $employeur : $unite);
        $contrats = $this->createStub(EntityRepository::class);
        $contrats->method('find')->willReturn(new TypeContrat());
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn(string $class) => match ($class) {
            Utilisateur::class => $utilisateurs,
            Entite::class => $entites,
            TypeContrat::class => $contrats,
        });
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(true);

        return new AgentService($em, $this->createStub(MailerService::class), $security, $this->createStub(TranslatorInterface::class));
    }

    private function modifier(AgentService $service, array $dates): Utilisateur
    {
        return $service->modificationUtilisateur(1, 'Nom', 'Prénom', 'agent@example.test', 1, 2, null, null, 3, true, null, [], [], null, null, null, $dates);
    }

    public function testDatesEgalesFinieOmissionEtEffacement(): void
    {
        $user = new Utilisateur();
        $service = $this->service($user);
        $this->modifier($service, ['date_debut_contrat' => '2024-02-29', 'date_fin_contrat' => '2024-02-29']);

        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new DateTimeNormalizer(), new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))]);
        foreach (['utilisateur:list', 'plateforme:detail'] as $groupe) {
            $data = $serializer->normalize($user, null, ['groups' => [$groupe]]);
            self::assertSame('2024-02-29', $data['date_debut_contrat']);
            self::assertSame('2024-02-29', $data['date_fin_contrat']);
        }

        $this->modifier($service, ['date_fin_contrat' => '2025-03-01']);
        self::assertSame('2025-03-01', $user->getDateFinContrat()?->format('Y-m-d'));
        $this->modifier($service, []);
        self::assertSame('2024-02-29', $user->getDateDebutContrat()?->format('Y-m-d'));
        self::assertSame('2025-03-01', $user->getDateFinContrat()?->format('Y-m-d'));
        $this->modifier($service, ['date_debut_contrat' => null, 'date_fin_contrat' => null]);
        self::assertNull($user->getDateDebutContrat());
        self::assertNull($user->getDateFinContrat());
    }

    public function testDatesInvalidesOuInverseesSontRejeteesSansModification(): void
    {
        $user = (new Utilisateur())
            ->setDateDebutContrat(new \DateTimeImmutable('2024-01-01'))
            ->setDateFinContrat(new \DateTimeImmutable('2024-12-31'));
        $service = $this->service($user);
        foreach ([
            ['date_debut_contrat' => '2024-02-30'],
            ['date_debut_contrat' => '0000-01-01'],
            ['date_debut_contrat' => '01/01/2024'],
            ['date_fin_contrat' => ''],
            ['date_fin_contrat' => ['2024-01-01']],
            ['date_fin_contrat' => '2023-12-31'],
            ['date_debut_contrat' => '2025-01-01'],
        ] as $dates) {
            try {
                $this->modifier($service, $dates);
                self::fail('Les dates invalides doivent être rejetées.');
            } catch (BadRequestHttpException $exception) {
                self::assertSame(400, $exception->getStatusCode());
            }
            self::assertSame('2024-01-01', $user->getDateDebutContrat()?->format('Y-m-d'));
            self::assertSame('2024-12-31', $user->getDateFinContrat()?->format('Y-m-d'));
        }
    }
}
