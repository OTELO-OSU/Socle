<?php

namespace App\Tests\Service;

use App\DTO\PlateformeHistoriqueDTO;
use App\Entity\Parametre;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Entity\PlateformeHistoriquePersonnel;
use App\Entity\Utilisateur;
use App\Security\Voter\PlateformeVoter;
use App\Service\PlateformeService;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class PlateformePersonnelSauvegardeTest extends TestCase
{
    private function utilisateur(int $id): Utilisateur
    {
        $utilisateur = new Utilisateur();
        (new \ReflectionProperty(Utilisateur::class, 'id'))->setValue($utilisateur, $id);

        return $utilisateur;
    }

    private function service(Plateforme $plateforme, array $utilisateurs, bool $peutGerer): PlateformeService
    {
        $plateformeRepository = $this->createStub(EntityRepository::class);
        $plateformeRepository->method('find')->willReturn($plateforme);
        $parametreRepository = $this->createStub(EntityRepository::class);
        $parametreRepository->method('findOneBy')->willReturn((new Parametre())->setValeur('2025'));
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn(string $class) => match ($class) {
                Plateforme::class => $plateformeRepository,
                Parametre::class => $parametreRepository,
            }
        );
        $em->method('getReference')->willReturnCallback(
            static fn(string $class, int $id) => $utilisateurs[$id]
        );
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(
            static fn(string $attribute) => $attribute === PlateformeVoter::SAUVEGARDER
                || ($attribute === PlateformeVoter::GERER_RESPONSABLES_PERSONNEL && $peutGerer)
        );
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Accès refusé');

        $service = (new \ReflectionClass(PlateformeService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PlateformeService::class, 'em'))->setValue($service, $em);
        (new \ReflectionProperty(PlateformeService::class, 'security'))->setValue($service, $security);
        (new \ReflectionProperty(PlateformeService::class, 'translator'))->setValue($service, $translator);

        return $service;
    }

    public function testEnregistrementEtRetraitDesResponsabilites(): void
    {
        $plateforme = new Plateforme();
        $historique = (new PlateformeHistorique())->setAnnee(2025);
        $plateforme->addPlateformeHistorique($historique);
        $utilisateur1 = $this->utilisateur(1);
        $utilisateur2 = $this->utilisateur(2);
        $existant = (new PlateformeHistoriquePersonnel())
            ->setUtilisateur($utilisateur1)
            ->setResponsablePlateforme(true)
            ->setResponsableScientifique(true);
        $historique->addPlateformeHistoriquePersonnel($existant);
        $service = $this->service($plateforme, [1 => $utilisateur1, 2 => $utilisateur2], true);

        $dto = new PlateformeHistoriqueDTO();
        $dto->id = 1;
        $dto->nom_officiel = 'Test';
        $dto->personnels = [
            ['utilisateur_id' => 1, 'quotite' => 50, 'responsable_scientifique' => false, 'responsable_technique' => true, 'responsable_plateforme' => false],
            ['utilisateur_id' => 2, 'quotite' => null, 'responsable_scientifique' => true, 'responsable_technique' => true, 'responsable_plateforme' => true],
        ];
        $service->sauvegarderPlateforme($dto, true);

        self::assertFalse($existant->isResponsableScientifique());
        self::assertTrue($existant->isResponsableTechnique());
        self::assertTrue($existant->isResponsablePlateforme());
        $nouveau = $historique->getPlateformeHistoriquePersonnels()->last();
        self::assertSame($utilisateur2, $nouveau->getUtilisateur());
        self::assertTrue($nouveau->isResponsableScientifique());
        self::assertTrue($nouveau->isResponsableTechnique());
        self::assertFalse($nouveau->isResponsablePlateforme());
        self::assertNull($nouveau->getQuotite());

        $dto->personnels = [
            ['utilisateur_id' => 1, 'quotite' => 25],
            ['utilisateur_id' => 2, 'quotite' => null, 'responsable_scientifique' => false, 'responsable_technique' => false],
        ];
        $service->sauvegarderPlateforme($dto, false);
        self::assertTrue($existant->isResponsableTechnique());
        self::assertFalse($nouveau->isResponsableScientifique());
        self::assertFalse($nouveau->isResponsableTechnique());
        self::assertFalse($historique->isBrouillon());
    }

    public function testUnEditeurSansDroitNePeutPasModifierLesResponsabilites(): void
    {
        $plateforme = new Plateforme();
        $historique = (new PlateformeHistorique())->setAnnee(2025);
        $plateforme->addPlateformeHistorique($historique);
        $utilisateur = $this->utilisateur(1);
        $personnel = (new PlateformeHistoriquePersonnel())->setUtilisateur($utilisateur)->setResponsableScientifique(true);
        $historique->addPlateformeHistoriquePersonnel($personnel);
        $service = $this->service($plateforme, [1 => $utilisateur], false);
        $dto = new PlateformeHistoriqueDTO();
        $dto->id = 1;
        $dto->nom_officiel = 'Test';
        $dto->personnels = [['utilisateur_id' => 1, 'quotite' => 30, 'responsable_scientifique' => true]];
        $service->sauvegarderPlateforme($dto, true);
        self::assertSame(30, $personnel->getQuotite());

        $dto->personnels[0]['responsable_scientifique'] = false;
        $this->expectException(AccessDeniedHttpException::class);
        $service->sauvegarderPlateforme($dto, true);
    }

    public function testUnEditeurSansDroitNePeutPasAjouterUnResponsable(): void
    {
        $plateforme = new Plateforme();
        $historique = (new PlateformeHistorique())->setAnnee(2025);
        $plateforme->addPlateformeHistorique($historique);
        $utilisateur = $this->utilisateur(1);
        $service = $this->service($plateforme, [1 => $utilisateur], false);
        $dto = new PlateformeHistoriqueDTO();
        $dto->id = 1;
        $dto->nom_officiel = 'Test';
        $dto->personnels = [['utilisateur_id' => 1, 'responsable_technique' => true]];

        try {
            $service->sauvegarderPlateforme($dto, true);
            self::fail('La modification des responsabilités devrait être refusée.');
        } catch (AccessDeniedHttpException) {
            self::assertCount(0, $historique->getPlateformeHistoriquePersonnels());
        }
    }

    public function testLesResponsablesEtAffiliateursPeuventGererLesResponsabilites(): void
    {
        $plateforme = new Plateforme();
        $historique = new PlateformeHistorique();
        $plateforme->addPlateformeHistorique($historique);
        $responsable = $this->utilisateur(1);
        $technique = $this->utilisateur(2);
        $scientifique = $this->utilisateur(5);
        $historique->addPlateformeHistoriquePersonnel((new PlateformeHistoriquePersonnel())->setUtilisateur($responsable)->setResponsablePlateforme(true));
        $historique->addPlateformeHistoriquePersonnel((new PlateformeHistoriquePersonnel())->setUtilisateur($technique)->setResponsableTechnique(true));
        $historique->addPlateformeHistoriquePersonnel((new PlateformeHistoriquePersonnel())->setUtilisateur($scientifique)->setResponsableScientifique(true));
        $admin = $this->utilisateur(3);
        $admin->setRoles(['ROLE_ADMIN']);
        $voter = new PlateformeVoter($this->createStub(TagService::class));

        foreach ([
            [$responsable, VoterInterface::ACCESS_GRANTED],
            [$admin, VoterInterface::ACCESS_GRANTED],
            [$technique, VoterInterface::ACCESS_GRANTED],
            [$scientifique, VoterInterface::ACCESS_GRANTED],
            [$this->utilisateur(4), VoterInterface::ACCESS_DENIED],
        ] as [$utilisateur, $resultat]) {
            $token = $this->createStub(TokenInterface::class);
            $token->method('getUser')->willReturn($utilisateur);
            self::assertSame($resultat, $voter->vote($token, $plateforme, [PlateformeVoter::GERER_RESPONSABLES_PERSONNEL]));
        }
    }

    public function testValidationDesResponsabilites(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $dto = new PlateformeHistoriqueDTO();
        $dto->personnels = [['utilisateur_id' => 1, 'responsable_scientifique' => 'false', 'responsable_technique' => null]];
        $errors = $validator->validateProperty($dto, 'personnels');

        self::assertCount(2, $errors);
        self::assertStringContainsString('responsable_scientifique', (string) $errors[0]->getPropertyPath());
        self::assertStringContainsString('responsable_technique', (string) $errors[1]->getPropertyPath());
    }
}
