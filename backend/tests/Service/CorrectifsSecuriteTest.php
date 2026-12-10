<?php

namespace App\Tests\Service;

use App\Entity\Entite;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Entity\PlateformeTags;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurMachine;
use App\Entity\UtilisateurTags;
use App\Security\Voter\PlateformeVoter;
use App\Service\HarvesterService;
use App\Service\PlateformeService;
use App\Service\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class CorrectifsSecuriteTest extends TestCase
{
    /** Avant correctif : appel de getLastHistorique() sur une Entite → Error (500) pour tout DU. */
    public function testLeDirecteurDUnitePeutExporterSonUnite(): void
    {
        $directeur = (new Utilisateur())->setRoles([])->setEmail('du@example.org');
        $autre = (new Utilisateur())->setRoles([])->setEmail('autre@example.org');
        $unite = (new Entite())->setNom('Unité')->setDirecteur($directeur);
        $voter = new PlateformeVoter($this->createStub(TagService::class));

        $vote = static fn(Utilisateur $u): int => $voter->vote(new UsernamePasswordToken($u, 'api', []), $unite, [PlateformeVoter::EXPORT_UNITE]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $vote($directeur));
        self::assertSame(VoterInterface::ACCESS_DENIED, $vote($autre));
    }

    private function plateforme(int $id, int $tag): Plateforme
    {
        $plateforme = new Plateforme();
        (new \ReflectionProperty(Plateforme::class, 'id'))->setValue($plateforme, $id);
        $plateforme->addPlateformeHistorique((new PlateformeHistorique())->setNomOfficiel('P' . $id)->setAnnee(2025)->setBrouillon(false));
        $plateforme->addPlateformeTag(new PlateformeTags($plateforme, $tag));

        return $plateforme;
    }

    /** @param int[] $tagsMachine */
    private function harvesterService(array $tagsMachine, array $plateformes): HarvesterService
    {
        $utilisateur = new Utilisateur();
        foreach ($tagsMachine as $tag) {
            $utilisateur->addUtilisateurTag(new UtilisateurTags($utilisateur, $tag));
        }
        $machines = $this->createStub(EntityRepository::class);
        $machines->method('findOneBy')->willReturn((new UtilisateurMachine())->setUtilisateur($utilisateur));
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($machines);

        $plateformeService = $this->createStub(PlateformeService::class);
        $plateformeService->method('getPlateformeAuxTags')->willReturnCallback(static function (array $tags) use ($plateformes): array {
            $associations = [];
            foreach ($plateformes as $p) {
                foreach ($p->getPlateformeTags() as $association) {
                    if (in_array($association->getTagId(), $tags, true)) {
                        $associations[] = $association;
                    }
                }
            }

            return $associations;
        });
        $plateformeService->method('getPlateformeAvecDernierHistorique')->willReturnCallback(
            static fn(int $id): Plateforme => current(array_filter($plateformes, static fn(Plateforme $p) => $p->getId() === $id))
        );

        return new HarvesterService($em, new MockHttpClient(), $this->createStub(Security::class), $plateformeService, $this->createStub(TranslatorInterface::class), new ArrayAdapter());
    }

    /** Avant correctif : /hmt/plateformes/export renvoyait toutes les plateformes, quels que soient les tags du HMT. */
    public function testExportMachineLimiteAuxTagsDuCompteMachine(): void
    {
        $plateformes = [$this->plateforme(1, 10), $this->plateforme(2, 20), $this->plateforme(3, 10)];

        $ids = static fn(array $liste): array => array_map(static fn(Plateforme $p) => $p->getId(), $liste);
        self::assertSame([1, 3], $ids($this->harvesterService([10], $plateformes)->getToutesLesPlateformesPourMachine('c', 's')));
        self::assertSame([1, 3], $ids($this->harvesterService([10], $plateformes)->getToutesLesPlateformesPourMachine('c', 's', 10)));
        self::assertSame([], $ids($this->harvesterService([10], $plateformes)->getToutesLesPlateformesPourMachine('c', 's', 20)), 'un filtre ne fait pas sortir du périmètre');
        self::assertSame([], $this->harvesterService([], $plateformes)->getToutesLesPlateformesPourMachine('c', 's'), 'HMT sans tag : rien');
    }

    /** Avant correctif : /hmt/plateforme/export-data-all renvoyait le détail de n'importe quelle plateforme. */
    public function testDetailExportMachineLimiteAuxTagsDuCompteMachine(): void
    {
        $plateformes = [$this->plateforme(1, 10), $this->plateforme(2, 20)];
        $service = $this->harvesterService([10], $plateformes);

        self::assertSame(1, $service->getPlateformeDetailPourMachineSansPermission('c', 's', 1)->getId());
        $this->expectException(AccessDeniedHttpException::class);
        $service->getPlateformeDetailPourMachineSansPermission('c', 's', 2);
    }
}
