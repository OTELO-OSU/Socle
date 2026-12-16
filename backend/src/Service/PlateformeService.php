<?php

namespace App\Service;

use App\DTO\PlateformeHistoriqueDTO;
use App\Entity\Bap;
use App\Entity\ContratMaintenance;
use App\Entity\ContributionTutelle;
use App\Entity\Corps;
use App\Entity\DeterminationTarifMethode;
use App\Entity\EmploiType;
use App\Entity\Entite;
use App\Entity\FinancementInstrument;
use App\Entity\Harvester;
use App\Entity\Instrument;
use App\Entity\ModaliteRecrutement;
use App\Entity\Operation;
use App\Entity\Parametre;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Entity\PlateformeHistoriquePersonnel;
use App\Entity\PlateformeHistoriqueTutelle;
use App\Entity\PlateformeTags;
use App\Entity\PosteFutur;
use App\Entity\Publications;
use App\Entity\Utilisateur;
use App\Entity\Ville;
use App\Security\Voter\PlateformeVoter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PlateformeService
{

    private const PLATEFORME_PAR_PAGE = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TagService $tagService,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly UniteService $uniteService,
        private readonly HttpClientInterface $httpClient,
        #[Autowire(lazy: true)]
        private readonly HarvesterService $harvesterService,
        private readonly PlateformePseudoIdMappingService $pseudoIdMappingService,
        private readonly CacheInterface $cache,
        private readonly NormalizerInterface $normalizer,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug = false,
    ) {}

    function getAnneeDeSaisieEnCours(): int
    {
        $anneeSaisieEnCours = $this->em->getRepository(Parametre::class)->findOneBy(["cle" => "annee_saisie_en_cours"]);
        if (!$anneeSaisieEnCours) throw new NotFoundHttpException($this->translator->trans('annee_saisie.exception.annee_saisie_nf'));
        return (int) $anneeSaisieEnCours->getValeur();
    }

    function dupliquerPlateformeHistorique(PlateformeHistorique $plateformeHisto): PlateformeHistorique
    {
        $anneeSaisieEnCours = $this->getAnneeDeSaisieEnCours();

        $recordDuplique = clone $plateformeHisto;
        $recordDuplique->setId(null);
        $recordDuplique->setAnnee($anneeSaisieEnCours);

        $this->reinitialiserCollectionsPlateformeHistorique($recordDuplique);
        $this->dupliquerRelationsPlateformeHistorique($plateformeHisto, $recordDuplique);

        $this->em->persist($recordDuplique);
        $this->em->flush();

        return $recordDuplique;
    }

    private function reinitialiserCollectionsPlateformeHistorique(PlateformeHistorique $plateformeHistorique): void
    {
        $propertyNames = [
            'plateformeHistoriqueTutelles',
            'plateformeHistoriquePersonnels',
            'posteFuturs',
            'contributionTutelles',
            'instruments',
            'publications',
        ];

        foreach ($propertyNames as $propertyName) {
            $property = new \ReflectionProperty(PlateformeHistorique::class, $propertyName);
            $property->setAccessible(true);
            $property->setValue($plateformeHistorique, new ArrayCollection());
        }
    }

    private function dupliquerRelationsPlateformeHistorique(PlateformeHistorique $source, PlateformeHistorique $target): void
    {
        foreach ($source->getPlateformeHistoriqueTutelles() as $plateformeHistoriqueTutelle) {
            $newRecord = new PlateformeHistoriqueTutelle();
            $newRecord->setPlateformeHistorique($target);
            $newRecord->setTutelle($plateformeHistoriqueTutelle->getTutelle());
            $newRecord->setPrincipale($plateformeHistoriqueTutelle->isPrincipale());
            $target->addPlateformeHistoriqueTutelle($newRecord);
            $this->em->persist($newRecord);
        }

        foreach ($source->getPlateformeHistoriquePersonnels() as $plateformeHistoriquePersonnel) {
            $newRecord = new PlateformeHistoriquePersonnel();
            $newRecord->setPlateformeHistorique($target);
            $newRecord->setUtilisateur($plateformeHistoriquePersonnel->getUtilisateur());
            $newRecord->setResponsableScientifique((bool) $plateformeHistoriquePersonnel->isResponsableScientifique());
            $newRecord->setResponsableTechnique((bool) $plateformeHistoriquePersonnel->isResponsableTechnique());
            $newRecord->setResponsablePlateforme((bool) $plateformeHistoriquePersonnel->isResponsablePlateforme());
            $newRecord->setQuotite((int) $plateformeHistoriquePersonnel->getQuotite());
            $target->addPlateformeHistoriquePersonnel($newRecord);
            $this->em->persist($newRecord);
        }

        foreach ($source->getContributionTutelles() as $contributionTutelle) {
            $newRecord = new ContributionTutelle();
            $newRecord->setPlateformeHistorique($target);
            $newRecord->setFinanceur($contributionTutelle->getFinanceur());
            $newRecord->setTaux((int) $contributionTutelle->getTaux());
            $target->addContributionTutelle($newRecord);
            $this->em->persist($newRecord);
        }

        $instrumentsMap = [];
        foreach ($source->getInstruments() as $instrument) {
            $newInstrument = $this->dupliquerInstrument($instrument, $target);
            $target->addInstrument($newInstrument);
            $this->em->persist($newInstrument);

            if ($instrument->getId() !== null) {
                $instrumentsMap[$instrument->getId()] = $newInstrument;
            }
        }

        foreach ($source->getInstruments() as $instrument) {
            $newInstrument = $instrument->getId() !== null ? ($instrumentsMap[$instrument->getId()] ?? null) : null;
            if ($newInstrument === null) {
                continue;
            }

            foreach ($instrument->getInstrumentMutualisations() as $mutualisation) {
                $newMutualisation = new \App\Entity\InstrumentMutualisation();

                $instrumentCible = $mutualisation->getInstrumentCible();
                if ($instrumentCible !== null && $instrumentCible->getId() !== null && isset($instrumentsMap[$instrumentCible->getId()])) {
                    $newMutualisation->setInstrumentCible($instrumentsMap[$instrumentCible->getId()]);
                } else {
                    $newMutualisation->setInstrumentCible($instrumentCible);
                }

                $newInstrument->addInstrumentMutualisation($newMutualisation);
                $this->em->persist($newMutualisation);
            }

            $financeursTraites = [];
            foreach ($instrument->getFinancementInstruments() as $financementInstrument) {
                $financeurId = $financementInstrument->getFinanceur()?->getId();
                if ($financeurId !== null) {
                    if (isset($financeursTraites[$financeurId])) {
                        continue;
                    }
                    $financeursTraites[$financeurId] = true;
                }

                $newFinancement = new \App\Entity\FinancementInstrument();
                $newFinancement->setFinanceur($financementInstrument->getFinanceur());
                $newFinancement->setTaux((int) $financementInstrument->getTaux());
                $newInstrument->addFinancementInstrument($newFinancement);
                $this->em->persist($newFinancement);
            }
        }

        foreach ($source->getPublications() as $publication) {
            $newRecord = new Publications();
            $newRecord->setPlateformeHistorique($target);
            $newRecord->setNumero($publication->getNumero());
            $newRecord->setDoi($publication->getDoi());
            $target->addPublication($newRecord);
            $this->em->persist($newRecord);
        }
    }

    private function dupliquerInstrument(Instrument $instrument, PlateformeHistorique $plateformeHistorique): Instrument
    {
        $newInstrument = new Instrument();
        $newInstrument->setPlateformeHistorique($plateformeHistorique);
        $newInstrument->setNom($instrument->getNom());
        $newInstrument->setNombre($instrument->getNombre());
        $newInstrument->setMarque($instrument->getMarque());
        $newInstrument->setModele($instrument->getModele());
        $newInstrument->setAnneeAcquisition($instrument->getAnneeAcquisition());
        $newInstrument->setCout($instrument->getCout());
        $newInstrument->setValeurRemplacement($instrument->getValeurRemplacement());
        $newInstrument->setDureeUtilisation($instrument->getDureeUtilisation());
        $newInstrument->setOperation($instrument->getOperation());
        $newInstrument->setAcheteur($instrument->getAcheteur());
        $newInstrument->setAccessibilite($instrument->getAccessibilite());
        $newInstrument->setOperateur($instrument->getOperateur());
        $newInstrument->setAnneeAchatEnvisagee($instrument->getAnneeAchatEnvisagee());
        $newInstrument->setFutur((bool) $instrument->isFutur());
        $newInstrument->setContratMaintenance($instrument->getContratMaintenance());
        $newInstrument->setCommentaireNatureContrat($instrument->getCommentaireNatureContrat());
        $newInstrument->setFournisseurContrat($instrument->getFournisseurContrat());
        $newInstrument->setMutualiseAutreInstrument((bool) $instrument->isMutualiseAutreInstrument());
        $newInstrument->setMutualiseSite((bool) $instrument->isMutualiseSite());
        $newInstrument->setMutualiseUmrOsu((bool) $instrument->isMutualiseUmrOsu());
        $newInstrument->setCoutMaintenance($instrument->getCoutMaintenance());

        return $newInstrument;
    }

    function creerPlateforme(string $nom)
    {
        if (!$this->security->isGranted('CREER', Plateforme::class)) throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.creer_plateforme'));

        //* Si il est DU ou DU délégué on force le laboratoire
        // Vérifier si il est Admin Dir Osu ou Dir Osu delegue
        $superUser = $this->security->isGranted('ROLE_DIR_OSU') || $this->security->isGranted('ROLE_DIR_OSU_DELEGUE') || $this->security->isGranted('ROLE_ADMIN');

        /** @var Utilisateur $user */
        $user = $this->security->getUser();
        $entites = $user->getEntites();
        $entitesDelegues = $user->getDeleguesDirecteur();

        $plateforme = new Plateforme();
        $plateformeHistorique = new PlateformeHistorique();
        $plateforme->addPlateformeHistorique($plateformeHistorique);
        $plateformeHistorique->setNomOfficiel($nom);
        $plateformeHistorique->setAnnee($this->getAnneeDeSaisieEnCours());
        $plateformeHistorique->setBrouillon(true);
        if (!$superUser) {
            $plateformeHistorique->setLaboratoireOperateur($entites->first() ?: $entitesDelegues->first());
        }

        $this->em->persist($plateforme);
        $this->em->persist($plateformeHistorique);
        $this->em->flush();

        return $plateforme;
    }

    function supprimerPlateforme(int $plateformeId)
    {
        $plateforme = $this->em->getRepository(Plateforme::class)->find($plateformeId);
        if (!$plateforme) throw new NotFoundHttpException($this->translator->trans('plateforme.exception.plateforme_nf'));

        if (!$this->security->isGranted('SUPPRIMER', $plateforme)) throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.supprimer_plateforme'));

        $this->em->remove($plateforme);
        $this->em->flush();
    }

    function sauvegarderPlateforme(PlateformeHistoriqueDTO $dto, bool $brouillon): array
    {
        /** @var Plateforme $plateforme * */
        $plateforme = $this->em->getRepository(Plateforme::class)->find($dto->id);
        if (!$plateforme) throw new NotFoundHttpException($this->translator->trans('plateforme.exception.plateforme_nf'));

        $plateformeHisto = $plateforme->getLastHistorique();
        if (!$plateformeHisto) throw new NotFoundHttpException($this->translator->trans('plateforme.exception.plateforme_nf'));
        if (!$this->security->isGranted('SAUVEGARDER', $plateformeHisto->getPlateforme())) throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.sauvegarder_plateforme'));

        if ($dto->personnels !== null && $this->responsabilitesOntChange($plateformeHisto, $dto->personnels)
            && !$this->security->isGranted(PlateformeVoter::GERER_RESPONSABLES_PERSONNEL, $plateforme)) {
            throw new AccessDeniedHttpException($this->translator->trans('admin.exception.affilier_plateforme'));
        }

        $anneeDto = $plateformeHisto->getAnnee();
        $anneeSaisie = $this->getAnneeDeSaisieEnCours();

        if ($anneeDto > $anneeSaisie) throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.sauvegarde_annee_saisie_superieur'));

        if ($anneeDto < $anneeSaisie) {
            $dernierRecord = $this->em->getRepository(PlateformeHistorique::class)->findOneBy(['plateforme' => $plateformeHisto->getPlateforme()], ['annee' => 'DESC']);
            if ($dernierRecord->getAnnee() < $anneeSaisie) {
                //* Duplication du record pour l'année de saisie en cours
                $plateformeHisto = $this->dupliquerPlateformeHistorique($plateformeHisto);
            } else {
                throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.sauvegarde_annee_saisie_inferieur'));
            }
        }
        $instrumentsCrees = [];
        $plateformeHisto = $this->ecraserChampsPlateforme($plateformeHisto, $dto, $instrumentsCrees);
        $plateformeHisto->setBrouillon($brouillon);
        $this->em->persist($plateformeHisto);
        $this->em->flush();

        return array_map(
            static fn(array $instrument): array => [
                'id_client' => $instrument['id_client'],
                'id' => $instrument['entite']->getId(),
            ],
            $instrumentsCrees
        );
    }

    private function responsabilitesOntChange(PlateformeHistorique $historique, array $personnels): bool
    {
        $existants = [];
        foreach ($historique->getPlateformeHistoriquePersonnels() as $personnel) {
            $existants[$personnel->getUtilisateur()->getId()] = $personnel;
        }

        foreach ($personnels as $personnel) {
            $existant = $existants[$personnel['utilisateur_id']] ?? null;
            if ((array_key_exists('responsable_scientifique', $personnel)
                    && $personnel['responsable_scientifique'] !== ($existant?->isResponsableScientifique() ?? false))
                || (array_key_exists('responsable_technique', $personnel)
                    && $personnel['responsable_technique'] !== ($existant?->isResponsableTechnique() ?? false))) {
                return true;
            }
        }

        return false;
    }

    function getPlateformePourcentage(PlateformeHistorique $plateformeHisto): float
    {
        $moyenne = [];

        $moyenne[] = \is_null($plateformeHisto->getNomOfficiel()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getSiteWeb()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getLaboratoireOperateur()) ? 0 : 1;
        $moyenne[] = empty($plateformeHisto->getTutellesPrincipalesIds()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getLatitude()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getLongitude()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getEspaceBureau()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getEspaceLaboratoire()) ? 0 : 1;
        $moyenne[] = empty($plateformeHisto->getPlateformeHistoriquePersonnels()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getNombreAutresEtudiants()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getNombreApprentisAlternants()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getMaterielConsommable()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContratEntretien()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getEtudePrestation()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getFluideEnergie()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getMissionFraisGeneraux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getDeterminationTarifPlateforme()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContributionTutelleTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContributionFondPublicTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContributionFondPriveTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContributionCreditTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContributionProjetRechercheTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getContributionStructurePiaTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->isLabellisationQualite()) ? 0 : 1;
        if ($plateformeHisto->isLabellisationQualite()) {
            $moyenne[] = \is_null($plateformeHisto->getNomLabellisationQualite()) ? 0 : 1;
        }
        $moyenne[] = \is_null($plateformeHisto->isProcedureTransparentePrestationExterieure()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->isProcedureTransparenteTous()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getModele772424Taux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getModele771224Taux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getModele572424Taux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getModele571224Taux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationFonctionnementTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationMaintenanceTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationDeveloppementTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationPanneTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationTempsMortTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationEquipeOperanteTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationCollaborationInterneTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationCollaborationExterneTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getUtilisationPrestationServiceTaux()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->isBgesRealise()) ? 0 : 1;
        if ($plateformeHisto->isBgesRealise()) {
            $moyenne[] = \is_null($plateformeHisto->getBgesDomicileTravail()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesMission()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesMissionExt()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesConsommable()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesEquipement()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesEnvoiEchantillon()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesBatiment()) ? 0 : 1;
            $moyenne[] = \is_null($plateformeHisto->getBgesDechet()) ? 0 : 1;
        }

        $moyenne[] = \is_null($plateformeHisto->getPublicationEquipeOperante()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getPublicationCollaborationInterne()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getPublicationCollaborationExterne()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getPublicationAutreType()) ? 0 : 1;
        $moyenne[] = \is_null($plateformeHisto->getPublicationThese()) ? 0 : 1;
        $moyenne[] = empty($plateformeHisto->getPublications()) ? 0 : 1;



        $totalChamps = count($moyenne);
        $champsRemplis = array_sum($moyenne);
        $pourcentage = $totalChamps > 0 ? ($champsRemplis / $totalChamps) * 100 : 0;

        // Fixer à 2 décimal
        $pourcentage = round($pourcentage, 2);

        return $pourcentage;
    }

    /**
     * @return list<array{id: int, nom: string, pseudoId: ?string}>
     */
    function getPlateformesInscription(): array
    {
        $rows = $this->em->getConnection()->executeQuery(
            'SELECT p.id, p.pseudo_id,
                    COALESCE(NULLIF(TRIM(ph.nom_officiel), \'\'), NULLIF(TRIM(p.pseudo_id), \'\'), \'Plateforme sans nom\') AS nom_officiel
             FROM plateforme p
             INNER JOIN plateforme_historique ph ON ph.id = (
                 SELECT ph2.id FROM plateforme_historique ph2
                 WHERE ph2.plateforme_id = p.id
                 ORDER BY ph2.annee DESC, ph2.id DESC
                 LIMIT 1
             )
             ORDER BY nom_officiel ASC, p.id ASC'
        )->fetchAllAssociative();

        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'nom' => $row['nom_officiel'],
            'pseudoId' => $row['pseudo_id'],
        ], $rows);
    }

    /**
     * Les données publiques sont mises en cache pendant une heure.
     * Les plateformes locales sont renvoyées sous forme de tableaux normalisés.
     *
     * @return array{plateformes: list<array>}
     */
    function getPlateformePublique(bool $localesSeulement = false): array
    {
        $plateformes = $this->cache->get('plateformes_publiques_locales_v2', function (ItemInterface $item): array {
            $idsQb = $this->em->getConnection()->createQueryBuilder();
            $idsQb
                ->select('p.id AS plateforme_id', 'ph.nom_officiel AS tri_nom_officiel')
                ->from('plateforme', 'p')
                ->innerJoin('p', 'plateforme_historique', 'ph', 'ph.plateforme_id = p.id')
                ->leftJoin('ph', 'plateforme_historique_personnel', 'pp', 'pp.plateforme_historique_id = ph.id')
                ->leftJoin('pp', 'utilisateur', 'u', 'u.id = pp.utilisateur_id')
                ->where('ph.annee = (SELECT MAX(ph2.annee) FROM plateforme_historique ph2 WHERE ph2.plateforme_id = p.id)')
                ->groupBy('p.id, ph.nom_officiel')
                ->orderBy('ph.nom_officiel', 'ASC');

            $idRows = $idsQb->executeQuery()->fetchAllAssociative();
            $plateformeIds = array_map(static fn(array $row): int => (int) $row['plateforme_id'], $idRows);
            $locales = $plateformeIds === [] ? [] : $this->em->getRepository(Plateforme::class)->findBy(['id' => $plateformeIds]);
            $ordreParId = array_flip($plateformeIds);
            usort(
                $locales,
                static fn(Plateforme $a, Plateforme $b): int => ($ordreParId[$a->getId()] ?? PHP_INT_MAX) <=> ($ordreParId[$b->getId()] ?? PHP_INT_MAX)
            );

            $item->expiresAfter(3600);
            return $this->normalizer->normalize($locales, 'json', ['groups' => ['plateforme:list:publique']]);
        });

        $harvesters = $localesSeulement ? [] : $this->em->getRepository(Harvester::class)->findAll();
        foreach ($harvesters as $harvester) {
            $host = $harvester->getHost();
            $cacheKey = 'plateformes_publiques_distantes_v2_' . substr(hash('sha256', json_encode([
                $host, $harvester->getClientId(), $harvester->getClientSecret()
            ], JSON_THROW_ON_ERROR)), 0, 29);

            $plateformesDistantes = $this->cache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($harvester, $host): array {
                try {
                    $response = $this->httpClient->request('GET', "https://$host/api/hmt/plateformes/publiques", [
                        'timeout' => 10,
                        'headers' => [
                            'Accept' => 'application/json',
                            'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
                        ],
                    ]);
                } catch (TransportExceptionInterface) {
                    $save = false;
                    return [];
                }

                if ($response->getStatusCode() >= 400) {
                    $save = false;
                    return [];
                }

                $distantes = $response->toArray(false);
                if (!array_is_list($distantes)) {
                    $save = false;
                    return [];
                }

                $item->expiresAfter(3600);
                return $distantes;
            });

            foreach ($plateformesDistantes as &$plateformeDistante) {
                if (is_array($plateformeDistante)) {
                    $plateformeDistante['instance_host'] = $host;
                    $plateformeDistante = $this->applyPseudoIdOverrideToRemotePlatform($plateformeDistante);
                }
            }
            unset($plateformeDistante);

            $plateformes = array_merge($plateformes, $plateformesDistantes);
        }

        usort(
            $plateformes,
            static function (array $left, array $right): int {
                $leftName = $left['dernier_historique']['nom_officiel'] ?? null;
                $rightName = $right['dernier_historique']['nom_officiel'] ?? null;

                return strcasecmp((string) $leftName, (string) $rightName);
            }
        );

        return ['plateformes' => $plateformes];
    }

    function getPlateformeParPage(int $page, ?string $search, ?array $tags, string $tri = 'habituel'): array
    {
        $mesures = [];
        $debutEtape = $this->debug ? hrtime(true) : null;
        $mesurerEtape = static function (string $nom) use (&$mesures, &$debutEtape): void {
            if ($debutEtape === null) return;
            $maintenant = hrtime(true);
            $mesures[$nom] = round(($maintenant - $debutEtape) / 1e6, 2);
            $debutEtape = $maintenant;
        };

        if ($this->security->getUser() === null) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.authentification_requise'));
        }

        if (!in_array($tri, ['habituel', 'validation_asc', 'validation_desc', 'modification_asc', 'modification_desc'], true)) {
            throw new BadRequestHttpException('Critère de tri invalide.');
        }

        $offset = ($page - 1) * self::PLATEFORME_PAR_PAGE;

        $conn = $this->em->getConnection();

        // 1) Récupérer les IDs candidats selon la recherche (sans filtrage d'autorisation).
        $idsQb = $conn->createQueryBuilder();
        $idsQb
            ->select('p.id AS plateforme_id', 'ph.nom_officiel AS tri_nom_officiel', 'p.pseudo_id AS tri_pseudo_id')
            ->from('plateforme', 'p')
            ->innerJoin('p', 'plateforme_historique', 'ph', 'ph.plateforme_id = p.id')
            ->leftJoin('ph', 'plateforme_historique_personnel', 'pp', 'pp.plateforme_historique_id = ph.id')
            ->leftJoin('pp', 'utilisateur', 'u', 'u.id = pp.utilisateur_id')
            ->leftJoin('p', 'plateforme_tags', 'pt', 'pt.plateforme_id = p.id')
            ->where('ph.annee = (SELECT MAX(ph2.annee) FROM plateforme_historique ph2 WHERE ph2.plateforme_id = p.id)');

        if ($tags) {
            $idsQb->andWhere('pt.tag_id IN (:tags)');
            $idsQb->setParameter('tags', $tags, ArrayParameterType::INTEGER);
        }

        if ($search) {
            $idsQb->andWhere('(
                ph.nom_officiel ILIKE :search
                OR ph.forme_developpee_nom_officiel ILIKE :search
                OR (
                    (
                        u.prenom ILIKE :search
                        OR u.nom ILIKE :search
                        OR u.email ILIKE :search
                        OR (COALESCE(u.prenom, \'\') || \' \' || COALESCE(u.nom, \'\')) ILIKE :search
                        OR (COALESCE(u.nom, \'\') || \' \' || COALESCE(u.prenom, \'\')) ILIKE :search
                    )
                    AND (
                        pp.responsable_scientifique = true
                        OR pp.responsable_technique = true
                    )
                OR p.pseudo_id ILIKE :search
                )
            )');
            $idsQb->setParameter('search', '%' . $search . '%');
        }

        $idsQb
            ->groupBy('p.id, ph.nom_officiel, p.pseudo_id')
            ->orderBy('p.pseudo_id IS NULL', 'ASC')
            ->addOrderBy('p.pseudo_id', 'ASC')
            ->addOrderBy('ph.nom_officiel', 'ASC');

        $idRows = $idsQb->executeQuery()->fetchAllAssociative();
        $plateformeIds = array_map(static fn(array $row): int => (int) $row['plateforme_id'], $idRows);
        $mesurerEtape('ids');

        // 2) Charger les entités candidates puis appliquer le voter LIRE.
        $plateformesAutorisees = [];
        if ($plateformeIds !== []) {
            $plateformesCandidates = $this->em->getRepository(Plateforme::class)->findBy(['id' => $plateformeIds]);

            // Conserver l'ordre défini par la requête IDs.
            $ordreParId = array_flip($plateformeIds);
            usort(
                $plateformesCandidates,
                static fn(Plateforme $a, Plateforme $b): int => ($ordreParId[$a->getId()] ?? PHP_INT_MAX) <=> ($ordreParId[$b->getId()] ?? PHP_INT_MAX)
            );

            $plateformesAutorisees = array_values(array_filter(
                $plateformesCandidates,
                fn(Plateforme $plateforme): bool => $this->security->isGranted(PlateformeVoter::LIRE, $plateforme)
            ));
        }
        $mesurerEtape('autorisations');

        $moissonnage = $this->harvesterService->getPlateformesMoissonnees();
        $plateformesMoissonnees = $moissonnage['plateformes'];
        $mesurerEtape('moissonnage');

        // Apply pseudo_id overrides to remote platforms
        $plateformesMoissonnees = array_map(
            fn(array $plateforme): array => $this->applyPseudoIdOverrideToRemotePlatform($plateforme),
            $plateformesMoissonnees
        );

        $plateformesDistantesFiltrees = array_filter(
            $plateformesMoissonnees,
            fn(array $plateforme): bool => (!$tags || count(array_intersect($tags, $plateforme['tags_ids'])) > 0)
                && (!$search || $this->plateformeMoissonneeCorrespondRecherche($plateforme, $search))
        );
        $plateformesAutorisees = array_merge($plateformesAutorisees, $plateformesDistantesFiltrees);
        usort($plateformesAutorisees, static function (Plateforme|array $a, Plateforme|array $b) use ($tri): int {
            $nomA = (string) ($a instanceof Plateforme ? $a->getLastHistorique()->getNomOfficiel() : ($a['dernier_historique']['nom_officiel'] ?? ''));
            $nomB = (string) ($b instanceof Plateforme ? $b->getLastHistorique()->getNomOfficiel() : ($b['dernier_historique']['nom_officiel'] ?? ''));

            if ($tri === 'habituel') {
                $pseudoA = ($a instanceof Plateforme ? $a->getPseudoId() : ($a['pseudoId'] ?? null)) ?? '';
                $pseudoB = ($b instanceof Plateforme ? $b->getPseudoId() : ($b['pseudoId'] ?? null)) ?? '';
                
                $comparaison = ($pseudoA === '') <=> ($pseudoB === '');
                if ($comparaison !== 0) return $comparaison;
                
                $comparaison = strcmp(mb_strtolower($pseudoA), mb_strtolower($pseudoB));
                if ($comparaison !== 0) return $comparaison;
                
                $nomNormaliseA = (new UnicodeString($nomA))->ascii()->lower()->toString();
                $nomNormaliseB = (new UnicodeString($nomB))->ascii()->lower()->toString();
                return strcmp($nomNormaliseA, $nomNormaliseB)
                    ?: strcmp($nomA, $nomB)
                    ?: (($a instanceof Plateforme ? $a->getId() : $a['id']) <=> ($b instanceof Plateforme ? $b->getId() : $b['id']))
                    ?: (($a instanceof Plateforme ? '' : ($a['instance_host'] ?? '')) <=> ($b instanceof Plateforme ? '' : ($b['instance_host'] ?? '')));
            }

            $validation = str_starts_with($tri, 'validation_');
            $timestamp = static function (Plateforme|array $plateforme) use ($validation): ?int {
                if ($plateforme instanceof Plateforme) {
                    $date = $validation ? $plateforme->getDateDerniereValidation() : $plateforme->getDateDernierEnregistrement();
                    return $date?->getTimestamp();
                }

                $date = $plateforme[$validation ? 'date_derniere_validation' : 'date_dernier_enregistrement'] ?? null;
                if (!is_string($date) || $date === '' || str_contains($date, "\0")) {
                    return null;
                }
                $timestamp = strtotime($date);
                return $timestamp === false ? null : $timestamp;
            };
            $dateA = $timestamp($a);
            $dateB = $timestamp($b);
            if ($dateA === null || $dateB === null) {
                $comparaison = ($dateB === null) <=> ($dateA === null);
            } else {
                $comparaison = $dateA <=> $dateB;
            }
            if (str_ends_with($tri, '_desc')) $comparaison = -$comparaison;
            if ($comparaison !== 0) return $comparaison;

            $pseudoA = ($a instanceof Plateforme ? $a->getPseudoId() : ($a['pseudoId'] ?? null)) ?? '';
            $pseudoB = ($b instanceof Plateforme ? $b->getPseudoId() : ($b['pseudoId'] ?? null)) ?? '';

            $comparaison = ($pseudoA === '') <=> ($pseudoB === '');
            if ($comparaison !== 0) return $comparaison;

            $comparaison = strcmp(mb_strtolower($pseudoA), mb_strtolower($pseudoB));
            if ($comparaison !== 0) return $comparaison;

            $comparaison = ($nomA <=> $nomB) ?: (($a instanceof Plateforme ? $a->getId() : $a['id']) <=> ($b instanceof Plateforme ? $b->getId() : $b['id']));
            if ($comparaison !== 0) return $comparaison;

            return ($a instanceof Plateforme ? '' : ($a['instance_host'] ?? ''))
                <=> ($b instanceof Plateforme ? '' : ($b['instance_host'] ?? ''));
        });

        // Paginer après application des autorisations et fusion des deux sources.
        $total = count($plateformesAutorisees);
        $plateformes = array_slice($plateformesAutorisees, $offset, self::PLATEFORME_PAR_PAGE);
        $mesurerEtape('tri_et_pagination');

        $detailPage = ['pourcentage_ms' => 0, 'lecture_seule_ms' => 0, 'acces_utilisateurs_ms' => 0];
        foreach ($plateformes as $plateforme) {
            if (is_array($plateforme)) continue;
            $debutDetail = $this->debug ? hrtime(true) : null;
            $plateforme->setPourcentageRemplissage($this->getPlateformePourcentage($plateforme->getLastHistorique()));
            if ($debutDetail !== null) {
                $maintenant = hrtime(true);
                $detailPage['pourcentage_ms'] += ($maintenant - $debutDetail) / 1e6;
                $debutDetail = $maintenant;
            }
            if ($this->security->isGranted(PlateformeVoter::READONLY, $plateforme)) {
                $plateforme->setReadonly(true);
            } else {
                $plateforme->setReadonly(false);
            }
            if ($debutDetail !== null) {
                $maintenant = hrtime(true);
                $detailPage['lecture_seule_ms'] += ($maintenant - $debutDetail) / 1e6;
                $debutDetail = $maintenant;
            }

            $ayantAcces = $this->em->getRepository(Utilisateur::class)->findUserAyantAccesPlateforme($plateforme);
            $plateforme->setAyantAcces($ayantAcces);
            if ($debutDetail !== null) {
                $detailPage['acces_utilisateurs_ms'] += (hrtime(true) - $debutDetail) / 1e6;
            }
        }
        $mesurerEtape('preparation_page');

        $tags = $this->getTagsCentrauxOuNull();
        $mesurerEtape('tags_centraux');

        // Compter combien de plateformes sont associées à chaque tag pour l'utilisateur courant.
        $tagsExport = [];
        foreach ($tags ?? [] as $tag) {
            $plateformesAvecTag = $this->getPlateformeAuxTags([$tag['id']]);
            $plateformesVisibles = array_filter(
                $plateformesAvecTag,
                fn(PlateformeTags $association): bool => $association->getPlateforme()->getLastHistorique() !== null
                    && $this->security->isGranted(PlateformeVoter::LIRE, $association->getPlateforme())
            );

            $nombreMoissonnees = count(array_filter(
                $plateformesMoissonnees,
                static fn(array $plateforme): bool => in_array($tag['id'], $plateforme['tags_ids'])
            ));

            if (count($plateformesVisibles) + $nombreMoissonnees === 0) {
                continue;
            }

            $tagsExport[] = [
                'id' => $tag["id"],
                'nom' => $tag["nom"],
                'nombre_plateformes' => count($plateformesVisibles) + $nombreMoissonnees,
            ];
        }
        $mesurerEtape('filtres');

        $unitesDistantes = $this->security->isGranted(PlateformeVoter::EXPORTER_ABSOLUMENT_TOUT, Plateforme::class)
            ? $this->harvesterService->getUnitesDistantesPourExport()
            : ['unites' => [], 'instances_indisponibles' => [], 'instances_anciennes' => []];
        $mesurerEtape('unites_distantes');
        $tagsUtilisateur = $this->tagService->getUtilisateurTags($this->security->getUser());
        $mesurerEtape('tags_utilisateur');
        $unitesUtilisateur = $this->uniteService->getUtilisateurUnites($this->security->getUser());
        $mesurerEtape('unites_utilisateur');

        if ($this->debug) {
            $mesures['detail_preparation_page_ms'] = array_map(static fn(float $duree): float => round($duree, 2), $detailPage);
            error_log('[Timer plateforme service ms] ' . json_encode($mesures, JSON_THROW_ON_ERROR));
        }

        return [
            'plateformes' => $plateformes,
            'page' => $page,
            'pages_total' => ceil($total / self::PLATEFORME_PAR_PAGE),
            'total' => $total,
            'instances_indisponibles' => $moissonnage['instances_indisponibles'],
            'tags_export' => $tagsUtilisateur,
            'unites_export' => $unitesUtilisateur,
            'unites_distantes_export' => $unitesDistantes['unites'],
            'instances_unites_indisponibles' => $unitesDistantes['instances_indisponibles'],
            'instances_unites_anciennes' => $unitesDistantes['instances_anciennes'],
            'tags_disponibles' => $tags !== null,
            'filtres' => $tagsExport
        ];
    }

    private function plateformeMoissonneeCorrespondRecherche(array $plateforme, string $search): bool
    {
        $historique = $plateforme['dernier_historique'];
        $champs = [
            $historique['nom_officiel'],
            $historique['forme_developpee_nom_officiel'] ?? '',
            $plateforme['pseudoId'] ?? $plateforme['pseudo_id'] ?? '',
        ];
        foreach ($historique['personnels'] ?? [] as $personnel) {
            if (($personnel['responsable_scientifique'] ?? false) || ($personnel['responsable_technique'] ?? false)) {
                foreach (['prenom', 'nom', 'email'] as $champ) {
                    $champs[] = $personnel['utilisateur'][$champ] ?? '';
                }
                $prenom = $personnel['utilisateur']['prenom'] ?? '';
                $nom = $personnel['utilisateur']['nom'] ?? '';
                $champs[] = $prenom . ' ' . $nom;
                $champs[] = $nom . ' ' . $prenom;
            }
        }
        foreach ($champs as $champ) {
            if (mb_stripos($champ ?? '', $search) !== false) return true;
        }
        return false;
    }

    function getPlateformeAuxTags(array $tagsIds)
    {
        return $this->em->getRepository(PlateformeTags::class)->findBy(["tagId" => $tagsIds]);
    }

    function getPlateformeAvecDernierHistorique(int $plateformeId, bool $byPassSecurity = false): Plateforme
    {
        if (!$byPassSecurity) {
            if ($this->security->getUser() === null) {
                throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.authentification_requise'));
            }
        }

        $plateforme = $this->em->getRepository(Plateforme::class)->find($plateformeId);
        if (!$plateforme) {
            throw new NotFoundHttpException($this->translator->trans('plateforme.exception.plateforme_nf'));
        }

        if (!$byPassSecurity) {
            if (!$this->security->isGranted(PlateformeVoter::LIRE, $plateforme)) {
                throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.acces_plateforme'));
            }
        }

        $dernierHistorique = $this->em->getRepository(PlateformeHistorique::class)->findOneBy(
            ['plateforme' => $plateforme],
            ['annee' => 'DESC']
        );

        if (!$dernierHistorique) {
            throw new NotFoundHttpException($this->translator->trans('plateforme.exception.plateforme_nf'));
        }

        $plateforme = $dernierHistorique->getPlateforme();
        if ($this->security->isGranted(PlateformeVoter::READONLY, $plateforme)) {
            $plateforme->setReadonly(true);
        } else {
            $plateforme->setReadonly(false);
        }

        return $plateforme;
    }

    public function getLocalPlateforme(int $plateformeId): Plateforme
    {
        $plateforme = $this->em->getRepository(Plateforme::class)->find($plateformeId);
        if (!$plateforme) {
            throw new NotFoundHttpException($this->translator->trans('plateforme.exception.plateforme_nf'));
        }
        return $plateforme;
    }

    public function updatePseudoIdForLocalPlateforme(int $plateformeId, ?string $pseudoId): void
    {
        $plateforme = $this->getLocalPlateforme($plateformeId);
        $plateforme->setPseudoId($pseudoId);
        $this->pseudoIdMappingService->removeLocalMappings($plateformeId);
        $this->em->flush();
    }

    public function getLocalPlateformesAvecPseudoId(): array
    {
        return array_values(array_filter(
            $this->em->getRepository(Plateforme::class)->findAll(),
            static fn(Plateforme $plateforme): bool => $plateforme->getPseudoId() !== null
        ));
    }

    public function getMappedPseudoIdForRemotePlatform(int $plateformeId, string $instanceHost): ?string
    {
        return $this->pseudoIdMappingService->getMappedPseudoId($plateformeId, $instanceHost);
    }

    private function synchroniserInstrumentsActuels(PlateformeHistorique $plateformeHisto, array $value, array &$instrumentsCrees): void
    {
        $payloadParId = [];
        foreach ($value as $instrument) {
            if ($instrument["id"] === null) {
                continue;
            }

            $payloadParId[$instrument["id"]] = $instrument;
        }

        $this->supprimerInstruments($plateformeHisto, $payloadParId, false);
        $this->modifierInstrumentsActuels($plateformeHisto, $payloadParId);
        $this->ajouterInstrumentsActuels($plateformeHisto, $payloadParId, $instrumentsCrees);
    }

    private function synchroniserInstrumentsFuturs(PlateformeHistorique $plateformeHisto, array $value, array &$instrumentsCrees): void
    {
        $payloadParId = [];
        foreach ($value as $instrument) {
            if ($instrument["id"] === null) {
                continue;
            }

            $payloadParId[$instrument["id"]] = $instrument;
        }

        $this->supprimerInstruments($plateformeHisto, $payloadParId, true);
        $this->modifierInstrumentsFuturs($plateformeHisto, $payloadParId);
        $this->ajouterInstrumentsFuturs($plateformeHisto, $payloadParId, $instrumentsCrees);
    }

    private function supprimerInstruments(PlateformeHistorique $plateformeHisto, array $payloadParId, bool $futur): void
    {
        foreach ($plateformeHisto->getInstruments() as $instrumentExistant) {
            if ($instrumentExistant->isFutur() !== $futur) {
                continue;
            }

            if ($instrumentExistant->getId() === null || !isset($payloadParId[$instrumentExistant->getId()])) {
                $this->supprimerDependancesInstrument($instrumentExistant);
                $plateformeHisto->getInstruments()->removeElement($instrumentExistant);
                $this->em->remove($instrumentExistant);
            }
        }
    }

    private function supprimerDependancesInstrument(Instrument $instrument): void
    {
        $financements = $this->em->getRepository(FinancementInstrument::class)->findBy([
            'instrument' => $instrument,
        ]);

        foreach ($financements as $financementInstrument) {
            $this->em->remove($financementInstrument);
        }

        $mutualisationsSortantes = $this->em->getRepository(\App\Entity\InstrumentMutualisation::class)->findBy([
            'instrumentSource' => $instrument,
        ]);

        foreach ($mutualisationsSortantes as $mutualisation) {
            $this->em->remove($mutualisation);
        }

        $mutualisationsEntrantes = $this->em->getRepository(\App\Entity\InstrumentMutualisation::class)->findBy([
            'instrumentCible' => $instrument,
        ]);

        foreach ($mutualisationsEntrantes as $mutualisationEntrante) {
            $this->em->remove($mutualisationEntrante);
        }
    }

    private function modifierInstrumentsActuels(PlateformeHistorique $plateformeHisto, array $payloadParId): void
    {
        foreach ($plateformeHisto->getInstruments() as $instrumentExistant) {
            if ($instrumentExistant->isFutur()) {
                continue;
            }

            if ($instrumentExistant->getId() === null || !isset($payloadParId[$instrumentExistant->getId()])) {
                continue;
            }

            $payload = $payloadParId[$instrumentExistant->getId()];
            $this->appliquerChampsInstrumentActuel($instrumentExistant, $payload);
            $this->synchroniserMutualisationsInstrumentActuel($instrumentExistant, $payload["mutualise_autre_instrument_ids"] ?? []);
            $this->synchroniserFinancementInstrument($instrumentExistant, $payload["source_financement"] ?? []);
        }
    }

    private function modifierInstrumentsFuturs(PlateformeHistorique $plateformeHisto, array $payloadParId): void
    {
        foreach ($plateformeHisto->getInstruments() as $instrumentExistant) {
            if (!$instrumentExistant->isFutur()) {
                continue;
            }

            if ($instrumentExistant->getId() === null || !isset($payloadParId[$instrumentExistant->getId()])) {
                continue;
            }

            $payload = $payloadParId[$instrumentExistant->getId()];
            $this->appliquerChampsInstrumentFutur($instrumentExistant, $payload);
            $this->synchroniserFinancementInstrument($instrumentExistant, $payload["source_financement"] ?? []);
        }
    }

    private function ajouterInstrumentsActuels(PlateformeHistorique $plateformeHisto, array $payloadParId, array &$instrumentsCrees): void
    {
        $idsExistants = [];
        foreach ($plateformeHisto->getInstruments() as $instrumentExistant) {
            if ($instrumentExistant->isFutur()) {
                continue;
            }

            if ($instrumentExistant->getId() !== null) {
                $idsExistants[$instrumentExistant->getId()] = true;
            }
        }

        foreach ($payloadParId as $id => $instrument) {
            if (isset($idsExistants[$id])) {
                continue;
            }

            $newInstrument = new Instrument();
            $newInstrument->setPlateformeHistorique($plateformeHisto);

            $this->appliquerChampsInstrumentActuel($newInstrument, $instrument);

            $plateformeHisto->addInstrument($newInstrument);
            $this->em->persist($newInstrument);
            $instrumentsCrees[] = ['id_client' => $instrument['id'], 'entite' => $newInstrument];

            $this->synchroniserMutualisationsInstrumentActuel($newInstrument, $instrument["mutualise_autre_instrument_ids"] ?? []);
            $this->synchroniserFinancementInstrument($newInstrument, $instrument["source_financement"] ?? []);

            $idsExistants[$id] = true;
        }
    }

    private function ajouterInstrumentsFuturs(PlateformeHistorique $plateformeHisto, array $payloadParId, array &$instrumentsCrees): void
    {
        $idsExistants = [];
        foreach ($plateformeHisto->getInstruments() as $instrumentExistant) {
            if (!$instrumentExistant->isFutur()) {
                continue;
            }

            if ($instrumentExistant->getId() !== null) {
                $idsExistants[$instrumentExistant->getId()] = true;
            }
        }

        foreach ($payloadParId as $id => $instrument) {
            if (isset($idsExistants[$id])) {
                continue;
            }

            $newInstrument = new Instrument();
            $newInstrument->setPlateformeHistorique($plateformeHisto);

            $this->appliquerChampsInstrumentFutur($newInstrument, $instrument);

            $plateformeHisto->addInstrument($newInstrument);
            $this->em->persist($newInstrument);
            $instrumentsCrees[] = ['id_client' => $instrument['id'], 'entite' => $newInstrument];

            $this->synchroniserFinancementInstrument($newInstrument, $instrument["source_financement"] ?? []);

            $idsExistants[$id] = true;
        }
    }

    private function appliquerChampsInstrumentActuel(Instrument $instrumentEntity, array $instrument): void
    {
        $this->appliquerChampsOptionnelsInstrument($instrumentEntity, $instrument);
        $instrumentEntity->setNom($instrument["nom"]);
        $instrumentEntity->setMarque($instrument["marque"]);
        $instrumentEntity->setModele($instrument["modele"]);
        $instrumentEntity->setNombre($instrument["nombre"]);

        if (($instrument["annee_acquisition"] ?? null) !== null) {
            $instrumentEntity->setAnneeAcquisition($instrument["annee_acquisition"]);
        } else {
            $instrumentEntity->setAnneeAcquisition(null);
        }

        $instrumentEntity->setCout($instrument["cout"]);
        $instrumentEntity->setValeurRemplacement($instrument["valeur_remplacement"]);
        $instrumentEntity->setDureeUtilisation($instrument["duree_utilisation"]);
        $instrumentEntity->setFutur(false);

        $contratMaintenanceId = $instrument["type_contrat_id"] ?? $instrument["contrat_maintenance_id"] ?? null;
        $instrumentEntity->setContratMaintenance($contratMaintenanceId !== null ? $this->em->getReference(ContratMaintenance::class, $contratMaintenanceId) : null);
        $instrumentEntity->setCommentaireNatureContrat($instrument["commentaire_nature_contrat"] ?? null);
        $instrumentEntity->setFournisseurContrat($instrument["fournisseur_contrat"] ?? null);
        $instrumentEntity->setMutualiseAutreInstrument($instrument["mutualise_autre_instrument"] ?? false);
        $instrumentEntity->setMutualiseSite($instrument["mutualise_site"] ?? false);
        $instrumentEntity->setMutualiseUmrOsu($instrument["mutualise_umr_osu"] ?? false);
        $instrumentEntity->setCoutMaintenance($instrument["cout_maintenance"] ?? null);
    }

    private function appliquerChampsInstrumentFutur(Instrument $instrumentEntity, array $instrument): void
    {
        $this->appliquerChampsOptionnelsInstrument($instrumentEntity, $instrument);
        $instrumentEntity->setNom($instrument["nom"]);
        $instrumentEntity->setMarque($instrument["marque"]);
        $instrumentEntity->setModele($instrument["modele"]);
        $instrumentEntity->setNombre($instrument["nombre"]);

        $instrumentEntity->setAnneeAchatEnvisagee($instrument["annee_achat_envisagee"] ?? null);
        $instrumentEntity->setCout($instrument["cout"]);
        $instrumentEntity->setOperation($instrument["operation_id"] ? $this->em->getReference(Operation::class, $instrument["operation_id"]) : null);
        $instrumentEntity->setFutur(true);
    }

    private function appliquerChampsOptionnelsInstrument(Instrument $instrumentEntity, array $instrument): void
    {
        if (array_key_exists('acheteur_id', $instrument)) {
            $acheteurId = $instrument['acheteur_id'];
            $instrumentEntity->setAcheteur($acheteurId === null ? null : $this->em->getReference(Entite::class, $acheteurId));
        }
        if (array_key_exists('accessibilite', $instrument)) {
            $instrumentEntity->setAccessibilite($instrument['accessibilite']);
        }
        if (array_key_exists('operateur', $instrument)) {
            $instrumentEntity->setOperateur($instrument['operateur']);
        }
    }

    private function synchroniserMutualisationsInstrumentActuel(Instrument $instrumentEntity, array $mutualisations): void
    {
        foreach ($instrumentEntity->getInstrumentMutualisations() as $record) {
            $instrumentMutualisationId = $record->getInstrumentCible()->getId();
            $detailExiste = false;
            foreach ($mutualisations as $mutualisation) {
                if ($mutualisation == $instrumentMutualisationId) {
                    $detailExiste = true;
                    break;
                }
            }

            if (!$detailExiste) {
                $this->em->remove($record);
            }
        }

        foreach ($mutualisations as $instrumentMutualisationId) {
            $detailExiste = false;
            foreach ($instrumentEntity->getInstrumentMutualisations() as $record) {
                if ($record->getInstrumentCible()->getId() == $instrumentMutualisationId) {
                    $detailExiste = true;
                    break;
                }
            }

            if (!$detailExiste) {
                $newRecord = new \App\Entity\InstrumentMutualisation();
                $instrumentCible = $this->em->getReference(\App\Entity\Instrument::class, $instrumentMutualisationId);
                $newRecord->setInstrumentCible($instrumentCible);
                $instrumentEntity->addInstrumentMutualisation($newRecord);
                $this->em->persist($newRecord);
            }
        }
    }

    private function normaliserSourcesFinancement(array $sourcesFinancement): array
    {
        $sourcesParFinanceur = [];
        foreach ($sourcesFinancement as $financeur) {
            if (!is_array($financeur) || !array_key_exists("financeur_id", $financeur)) {
                continue;
            }

            $financeurId = (int) $financeur["financeur_id"];
            if ($financeurId <= 0) {
                continue;
            }

            $sourcesParFinanceur[$financeurId] = [
                "financeur_id" => $financeurId,
                "taux" => $financeur["taux"] ?? 0,
            ];
        }

        return $sourcesParFinanceur;
    }

    private function synchroniserFinancementInstrument(Instrument $instrumentEntity, array $sourcesFinancement): void
    {
        $sourcesParFinanceur = $this->normaliserSourcesFinancement($sourcesFinancement);

        $financementExistant = $instrumentEntity->getFinancementInstruments();
        $financeursExistants = [];
        $financeursTraites = [];
        foreach ($financementExistant as $financement) {
            $financeurId = $financement->getFinanceur()->getId();

            // Un seul financement par financeur et par instrument: supprimer les doublons historiques.
            if (isset($financeursTraites[$financeurId])) {
                $this->em->remove($financement);
                continue;
            }

            $financeursTraites[$financeurId] = true;
            $financeursExistants[$financeurId] = true;
            $financementExiste = array_key_exists($financeurId, $sourcesParFinanceur);

            if ($financementExiste) {
                $financement->setTaux((int) $sourcesParFinanceur[$financeurId]["taux"]);
            } else {
                $this->em->remove($financement);
            }
        }

        foreach ($sourcesParFinanceur as $financeurId => $financeur) {
            if (!isset($financeursExistants[$financeurId])) {
                $newFinanceur = $this->em->getReference(Entite::class, $financeurId);
                $newFinancement = new FinancementInstrument();
                $newFinancement->setFinanceur($newFinanceur);
                $newFinancement->setTaux((int) $financeur["taux"]);
                $instrumentEntity->addFinancementInstrument($newFinancement);
                $this->em->persist($newFinancement);
                $financeursExistants[$financeurId] = true;
            }
        }
    }

    function ecraserChampsPlateforme(PlateformeHistorique $plateformeHisto, PlateformeHistoriqueDTO $dto, array &$instrumentsCrees): PlateformeHistorique
    {
        foreach ($dto as $key => $value) {
            switch ($key) {
                case 'nom_officiel':
                    $plateformeHisto->setNomOfficiel($value);
                    break;
                case 'forme_developpee_nom_officiel':
                    $plateformeHisto->setFormeDeveloppeeNomOfficiel($value);
                    break;
                case 'site_web':
                    $plateformeHisto->setSiteWeb($value);
                    break;
                case 'description':
                    $plateformeHisto->setDescription($value);
                    break;
                case 'ville_id':
                    if ($value === null) {
                        $plateformeHisto->setVille(null);
                        break;
                    } else {
                        $plateformeHisto->setVille($this->em->getReference(Ville::class, $value));
                        break;
                    }

                case 'logo_url':
                    $plateformeHisto->setLogoUrl($value);
                    break;
                case 'autre_type_labellisation':
                    $plateformeHisto->setAutreTypeLabellisation($value);
                    break;
                case 'laboratoire_operateur_id':
                    /** @var Utilisateur $user */
                    $user = $this->security->getUser();

                    $superUser = $this->security->isGranted('ROLE_ADMIN') || $this->security->isGranted('ROLE_DIR_OSU') || $this->security->isGranted('ROLE_DIR_OSU_DELEGUE');

                    if ($superUser) {
                        if ($value === null) {
                            $plateformeHisto->setLaboratoireOperateur(null);
                        } else {
                            $plateformeHisto->setLaboratoireOperateur($this->em->getReference(Entite::class, $value));
                        }
                    }
                    break;
                case 'tutelles_principales_ids':
                    $tutellePrincipaleActuelle = $plateformeHisto->getPlateformeHistoriqueTutelles();
                    foreach ($tutellePrincipaleActuelle as $record) {
                        if ($record->isPrincipale() && !in_array($record->getTutelle()->getId(), $value)) {
                            // La tutelle principale actuelle n'est plus dans la liste des tutelles principales, elle doit être supprimée
                            $plateformeHisto->removePlateformeHistoriqueTutelle($record);
                            $this->em->remove($record);
                        }
                    }
                    foreach ($value as $tutelleId) {
                        $existeDeja = false;
                        foreach ($tutellePrincipaleActuelle as $record) {
                            if ($record->isPrincipale() && $record->getTutelle()->getId() === $tutelleId) {
                                // La tutelle principale existe déjà, pas besoin de la recréer
                                $existeDeja = true;
                                break;
                            }
                        }
                        if (!$existeDeja) {
                            // La tutelle principale n'existe pas encore, elle doit être créée
                            $newRecord = new PlateformeHistoriqueTutelle();
                            $newRecord->setPlateformeHistorique($plateformeHisto);
                            $tutellePrincipale = $this->em->getReference(Entite::class, $tutelleId);
                            $newRecord->setTutelle($tutellePrincipale);
                            $newRecord->setPrincipale(true);
                            $plateformeHisto->addPlateformeHistoriqueTutelle($newRecord);
                            $this->em->persist($newRecord);
                        }
                    }
                    break;
                case 'tutelles_secondaires_ids':
                    $tutelleSecondaireActuelle = $plateformeHisto->getPlateformeHistoriqueTutelles();
                    foreach ($tutelleSecondaireActuelle as $record) {
                        if (!$record->isPrincipale() && !in_array($record->getTutelle()->getId(), $value)) {
                            // La tutelle secondaire actuelle n'est plus dans la liste des tutelles secondaires, elle doit être supprimée
                            $plateformeHisto->removePlateformeHistoriqueTutelle($record);
                            $this->em->remove($record);
                        }
                    }
                    foreach ($value as $tutelleId) {
                        $existeDeja = false;
                        foreach ($tutelleSecondaireActuelle as $record) {
                            if (!$record->isPrincipale() && $record->getTutelle()->getId() === $tutelleId) {
                                // La tutelle secondaire existe déjà, pas besoin de la recréer
                                $existeDeja = true;
                                break;
                            }
                        }
                        if (!$existeDeja) {
                            // La tutelle secondaire n'existe pas encore, elle doit être créée
                            $newRecord = new PlateformeHistoriqueTutelle();
                            $newRecord->setPlateformeHistorique($plateformeHisto);
                            $tutellePrincipale = $this->em->getReference(Entite::class, $tutelleId);
                            $newRecord->setTutelle($tutellePrincipale);
                            $newRecord->setPrincipale(false);
                            $plateformeHisto->addPlateformeHistoriqueTutelle($newRecord);
                            $this->em->persist($newRecord);
                        }
                    }
                    break;
                case 'latitude':
                    $plateformeHisto->setLatitude($value);
                    break;
                case 'longitude':
                    $plateformeHisto->setLongitude($value);
                    break;
                case 'espace_bureau':
                    $plateformeHisto->setEspaceBureau($value);
                    break;
                case 'espace_laboratoire':
                    $plateformeHisto->setEspaceLaboratoire($value);
                    break;
                case 'personnels':
                    // Supprimer parmis les actuelles ceux qui n'existe plus
                    foreach ($plateformeHisto->getPlateformeHistoriquePersonnels() as $personnelExistant) {
                        $utilisateurId = $personnelExistant->getUtilisateur()?->getId();
                        $existeEncore = false;
                        foreach ($value as $perso) {
                            if ($perso["utilisateur_id"] == $utilisateurId) {
                                $existeEncore = true;
                                break;
                            }
                        }

                        if (!$existeEncore) {
                            $editeur = $personnelExistant->isResponsablePlateforme() || $personnelExistant->isResponsableScientifique() || $personnelExistant->isResponsableTechnique();
                            if (!$editeur) {
                                $plateformeHisto->removePlateformeHistoriquePersonnel($personnelExistant);
                                $this->em->remove($personnelExistant);
                            }
                        }
                    }

                    // Ajouter les nouveaux
                    foreach ($value as $perso) {
                        $nouveauItilisateurId = $perso["utilisateur_id"];
                        $existeDeja = false;
                        foreach ($plateformeHisto->getPlateformeHistoriquePersonnels() as $personnelExistant) {
                            if ($personnelExistant->getUtilisateur()->getId() == $nouveauItilisateurId) {
                                $existeDeja = true;
                                // Overrider la quotité
                                $personnelExistant->setQuotite($perso["quotite"] ?? null);
                                if (array_key_exists('responsable_scientifique', $perso)) {
                                    $personnelExistant->setResponsableScientifique($perso['responsable_scientifique']);
                                }
                                if (array_key_exists('responsable_technique', $perso)) {
                                    $personnelExistant->setResponsableTechnique($perso['responsable_technique']);
                                }
                                break;
                            }
                        }
                        if (!$existeDeja) {
                            $newRecord = new PlateformeHistoriquePersonnel();
                            $newRecord->setPlateformeHistorique($plateformeHisto);
                            $utilisateur = $this->em->getReference(Utilisateur::class, $nouveauItilisateurId);
                            $newRecord->setUtilisateur($utilisateur);
                            $newRecord->setResponsableScientifique($perso['responsable_scientifique'] ?? false);
                            $newRecord->setResponsableTechnique($perso['responsable_technique'] ?? false);
                            $newRecord->setResponsablePlateforme(false);
                            $newRecord->setQuotite($perso["quotite"] ?? null);
                            $plateformeHisto->addPlateformeHistoriquePersonnel($newRecord);
                            $this->em->persist($newRecord);
                        }
                    }
                    break;
                case 'nombre_autres_etudiants':
                    $plateformeHisto->setNombreAutresEtudiants($value);
                    break;
                case 'nombre_apprentis_alternants':
                    $plateformeHisto->setNombreApprentisAlternants($value);
                    break;
                case 'postes_futurs':
                    if (!is_array($value)) {
                        break;
                    }

                    $postesParRang = [];
                    foreach ($value as $poste) {
                        if (!isset($poste["rang_numerateur"], $poste["rang_denominateur"])) {
                            continue;
                        }

                        $cleRang = $poste["rang_numerateur"] . '/' . $poste["rang_denominateur"];
                        $postesParRang[$cleRang] = $poste;
                    }

                    foreach ($plateformeHisto->getPosteFuturs() as $posteFuturExistant) {
                        $cleRang = $posteFuturExistant->getRangNumerateur() . '/' . $posteFuturExistant->getRangDenominateur();
                        if (!array_key_exists($cleRang, $postesParRang)) {
                            $plateformeHisto->removePosteFutur($posteFuturExistant);
                            $this->em->remove($posteFuturExistant);
                            continue;
                        }

                        $poste = $postesParRang[$cleRang];

                        // Overrider les champs du poste futur
                        $posteFuturExistant->setCorps($this->em->getReference(Corps::class, $poste["corps_id"]));
                        $posteFuturExistant->setEmployeur($this->em->getReference(Entite::class, $poste["employeur_id"]));
                        $posteFuturExistant->setModaliteRecrutement($this->em->getReference(ModaliteRecrutement::class, $poste["modalite_recrutement_id"]));
                        $posteFuturExistant->setQuotite($poste["quotite"]);

                        // Supprimer les baps en trop
                        $nouvellesBaps = $poste["baps_ids"] ?? [];
                        foreach ($posteFuturExistant->getBaps() as $bapExistant) {
                            $bapId = $bapExistant->getId();
                            $bapExiste = false;
                            foreach ($nouvellesBaps as $bap) {
                                if ($bap == $bapId) {
                                    $bapExiste = true;
                                    break;
                                }
                            }
                            if (!$bapExiste) {
                                $posteFuturExistant->removeBap($bapExistant);
                            }
                        }

                        // Ajouter les nouveaux baps
                        foreach ($nouvellesBaps as $bap) {
                            $bapExiste = false;
                            foreach ($posteFuturExistant->getBaps() as $bapExistant) {
                                if ($bapExistant->getId() == $bap) {
                                    $bapExiste = true;
                                    break;
                                }
                            }
                            if (!$bapExiste) {
                                $newBap = $this->em->getReference(Bap::class, $bap);
                                $posteFuturExistant->addBap($newBap);
                            }
                        }

                        // Supprimer les emplois type en trop
                        $nouveauxEt = $poste["emploi_types_ids"] ?? [];
                        foreach ($posteFuturExistant->getEmploiTypes() as $etExistant) {
                            $etId = $etExistant->getId();
                            $etExiste = false;
                            foreach ($nouveauxEt as $et) {
                                if ($et == $etId) {
                                    $etExiste = true;
                                    break;
                                }
                            }
                            if (!$etExiste) {
                                $posteFuturExistant->removeEmploiType($etExistant);
                            }
                        }

                        // Ajouter les nouveaux emplois types
                        foreach ($nouveauxEt as $et) {
                            $etExiste = false;
                            foreach ($posteFuturExistant->getEmploiTypes() as $etExistant) {
                                if ($etExistant->getId() == $et) {
                                    $etExiste = true;
                                    break;
                                }
                            }
                            if (!$etExiste) {
                                $newEt = $this->em->getReference(EmploiType::class, $et);
                                $posteFuturExistant->addEmploiType($newEt);
                            }
                        }

                        $this->em->persist($posteFuturExistant);
                        unset($postesParRang[$cleRang]);
                    }

                    // Ajouter les postes futurs manquants, identifiés par le rang.
                    foreach ($postesParRang as $poste) {
                        $newPosteFutur = new PosteFutur();
                        $newPosteFutur->setRangNumerateur($poste["rang_numerateur"]);
                        $newPosteFutur->setRangDenominateur($poste["rang_denominateur"]);
                        $newPosteFutur->setCorps($this->em->getReference(Corps::class, $poste["corps_id"]));
                        $newPosteFutur->setEmployeur($this->em->getReference(Entite::class, $poste["employeur_id"]));
                        $newPosteFutur->setModaliteRecrutement($this->em->getReference(ModaliteRecrutement::class, $poste["modalite_recrutement_id"]));
                        $newPosteFutur->setQuotite($poste["quotite"]);

                        foreach (($poste["baps_ids"] ?? []) as $bap) {
                            $newBap = $this->em->getReference(Bap::class, $bap);
                            $newPosteFutur->addBap($newBap);
                        }

                        foreach (($poste["emploi_types_ids"] ?? []) as $et) {
                            $newEt = $this->em->getReference(EmploiType::class, $et);
                            $newPosteFutur->addEmploiType($newEt);
                        }

                        $plateformeHisto->addPosteFutur($newPosteFutur);
                        $this->em->persist($newPosteFutur);
                    }
                    break;
                case "instruments":
                    if (!is_array($value)) {
                        break;
                    }

                    $instrumentsActuels = array_values(array_filter(
                        $value,
                        static fn(array $instrument): bool => ($instrument["futur"] ?? false) !== true
                    ));

                    $instrumentsFuturs = array_values(array_filter(
                        $value,
                        static fn(array $instrument): bool => ($instrument["futur"] ?? false) === true
                    ));
                    $this->synchroniserInstrumentsActuels($plateformeHisto, $instrumentsActuels, $instrumentsCrees);
                    $this->synchroniserInstrumentsFuturs($plateformeHisto, $instrumentsFuturs, $instrumentsCrees);
                    break;
                case "materiel_consommable":
                    $plateformeHisto->setMaterielConsommable($value);
                    break;
                case "contrat_entretien":
                    $plateformeHisto->setContratEntretien($value);
                    break;
                case "etude_prestation":
                    $plateformeHisto->setEtudePrestation($value);
                    break;
                case "fluide_energie":
                    $plateformeHisto->setFluideEnergie($value);
                    break;
                case "mission_frais_generaux":
                    $plateformeHisto->setMissionFraisGeneraux($value);
                    break;
                case "determination_tarif_plateforme_id":
                    $plateformeHisto->setDeterminationTarifPlateforme($value !== null ? $this->em->getReference(DeterminationTarifMethode::class, $value) : null);
                    break;
                case "contribution_tutelle_taux":
                    $plateformeHisto->setContributionTutelleTaux($value);
                    break;
                case "contribution_tutelle_detail":
                    $detailActuel = $plateformeHisto->getContributionTutelles();
                    foreach ($detailActuel as $record) {
                        $entiteId = $record->getFinanceur()->getId();
                        $existeDeja = false;
                        foreach ($value as $detail) {
                            if ($detail["financeur_id"] == $entiteId) {
                                $existeDeja = true;
                                // Overrider les champs du detail
                                $record->setTaux($detail["taux"]);
                                break;
                            }
                        }
                        if (!$existeDeja) {
                            // Le detail n'existe plus, il doit être supprimé
                            $plateformeHisto->removeContributionTutelle($record);
                            $this->em->remove($record);
                        }
                    }
                    if (is_array($value)) {
                        foreach ($value as $detail) {
                            $entiteId = $detail["financeur_id"];
                            $existeDeja = false;
                            foreach ($detailActuel as $record) {
                                if ($record->getFinanceur()->getId() == $entiteId) {
                                    // Le detail existe déjà, pas besoin de le recréer
                                    $existeDeja = true;
                                    break;
                                }
                            }
                            if (!$existeDeja) {
                                // Le detail n'existe pas encore, il doit être créé
                                $newRecord = new ContributionTutelle();
                                $newRecord->setPlateformeHistorique($plateformeHisto);
                                $financeur = $this->em->getReference(Entite::class, $entiteId);
                                $newRecord->setFinanceur($financeur);
                                $newRecord->setTaux($detail["taux"]);
                                $plateformeHisto->addContributionTutelle($newRecord);
                                $this->em->persist($newRecord);
                            }
                        }
                    }
                    break;
                case "contribution_fond_public_taux":
                    $plateformeHisto->setContributionFondPublicTaux($value);
                    break;
                case "contribution_fond_prive_taux":
                    $plateformeHisto->setContributionFondPriveTaux($value);
                    break;
                case "contribution_credit_taux":
                    $plateformeHisto->setContributionCreditTaux($value);
                    break;
                case "contribution_projet_recherche_taux":
                    $plateformeHisto->setContributionProjetRechercheTaux($value);
                    break;
                case "contribution_structure_pia_taux":
                    $plateformeHisto->setContributionStructurePiaTaux($value);
                    break;
                case "dotation_instrument_national":
                    $plateformeHisto->setDotationInstrumentNational($value);
                    break;
                case "labellisation_qualite":
                    $plateformeHisto->setLabellisationQualite($value);
                    break;
                case "nom_labelisation_qualite":
                    $plateformeHisto->setNomLabellisationQualite($value);
                    break;
                case "procedure_transparente_tous":
                    $plateformeHisto->setProcedureTransparenteTous($value);
                    break;
                case "procedure_transparente_prestation_exterieure":
                    $plateformeHisto->setProcedureTransparentePrestationExterieure($value);
                    break;
                case "accueil_international_taux":
                    $plateformeHisto->setAccueilInternationalTaux($value);
                    break;
                case "modele_77_2424_taux":
                    $plateformeHisto->setModele772424Taux($value);
                    break;
                case "modele_77_1224_taux":
                    $plateformeHisto->setModele771224Taux($value);
                    break;
                case "modele_57_2424_taux":
                    $plateformeHisto->setModele572424Taux($value);
                    break;
                case "modele_57_1224_taux":
                    $plateformeHisto->setModele571224Taux($value);
                    break;
                case "utilisation_fonctionnement_taux":
                    $plateformeHisto->setUtilisationFonctionnementTaux($value);
                    break;
                case "utilisation_maintenance_taux":
                    $plateformeHisto->setUtilisationMaintenanceTaux($value);
                    break;
                case "utilisation_developpement_taux":
                    $plateformeHisto->setUtilisationDeveloppementTaux($value);
                    break;
                case "utilisation_panne_taux":
                    $plateformeHisto->setUtilisationPanneTaux($value);
                    break;
                case "utilisation_temps_mort_taux":
                    $plateformeHisto->setUtilisationTempsMortTaux($value);
                    break;
                case "utilisation_equipe_operante_taux":
                    $plateformeHisto->setUtilisationEquipeOperanteTaux($value);
                    break;
                case "utilisation_collaboration_interne_taux":
                    $plateformeHisto->setUtilisationCollaborationInterneTaux($value);
                    break;
                case "utilisation_collaboration_externe_taux":
                    $plateformeHisto->setUtilisationCollaborationExterneTaux($value);
                    break;
                case "utilisation_prestation_service_taux":
                    $plateformeHisto->setUtilisationPrestationServiceTaux($value);
                    break;
                case "bges_realise":
                    $plateformeHisto->setBgesRealise($value);
                    break;
                case "bges_domicile_travail":
                    $plateformeHisto->setBgesDomicileTravail($value);
                    break;
                case "bges_mission":
                    $plateformeHisto->setBgesMission($value);
                    break;
                case "bges_mission_ext":
                    $plateformeHisto->setBgesMissionExt($value);
                    break;
                case "bges_consommable":
                    $plateformeHisto->setBgesConsommable($value);
                    break;
                case "bges_equipement":
                    $plateformeHisto->setBgesEquipement($value);
                    break;
                case "bges_envoi_echantillon":
                    $plateformeHisto->setBgesEnvoiEchantillon($value);
                    break;
                case "bges_batiment":
                    $plateformeHisto->setBgesBatiment($value);
                    break;
                case "bges_dechet":
                    $plateformeHisto->setBgesDechet($value);
                    break;
                case "publication_equipe_operante":
                    $plateformeHisto->setPublicationEquipeOperante($value);
                    break;
                case "publication_collaboration_interne":
                    $plateformeHisto->setPublicationCollaborationInterne($value);
                    break;
                case "publication_collaboration_externe":
                    $plateformeHisto->setPublicationCollaborationExterne($value);
                    break;
                case "publication_autre_type":
                    $plateformeHisto->setPublicationAutreType($value);
                    break;
                case "publication_these":
                    $plateformeHisto->setPublicationThese($value);
                    break;
                case "nom_labellisation_qualite":
                    $plateformeHisto->setNomLabellisationQualite($value);
                    break;
                case "publications":
                    $publiTraitees = [];
                    foreach ($plateformeHisto->getPublications() as $publicationExistant) {
                        $publicationId = $publicationExistant->getNumero();
                        $existeDeja = false;
                        foreach ($value as $publication) {
                            if ($publication["numero"] == $publicationId) {
                                $existeDeja = true;
                                $publicationExistant->setDoi($publication["doi"]);
                                $publiTraitees[] = $publication["numero"];
                                break;
                            }
                        }
                        if (!$existeDeja) {
                            // La publication n'existe plus, elle doit être supprimée
                            $plateformeHisto->removePublication($publicationExistant);
                            $this->em->remove($publicationExistant);
                        }
                    }

                    foreach ($value as $publication) {
                        $publicationId = $publication["numero"];
                        if (in_array($publicationId, $publiTraitees)) {
                            continue;
                        }

                        // La publication n'existe pas encore, elle doit être créée
                        $newPublication = new Publications();
                        $newPublication->setPlateformeHistorique($plateformeHisto);
                        $newPublication->setNumero($publicationId);
                        $newPublication->setDoi($publication["doi"]);
                        $plateformeHisto->addPublication($newPublication);
                        $this->em->persist($newPublication);
                    }
                    break;
                case "tags_ids":
                    if ($this->security->isGranted(PlateformeVoter::TAG, $plateformeHisto->getPlateforme())) {
                        try {
                            $this->tagService->tagPlateforme($plateformeHisto->getPlateforme()->getId(), $value ?? []);
                        } catch (Exception $e) {
                            // Erreur siliencieuse

                        }
                    }
                    break;
            }
        }

        return $plateformeHisto;
    }

    private function applyPseudoIdOverrideToRemotePlatform(array $plateforme): array
    {
        // Check if this is a remote platform (has instance_host field)
        if (isset($plateforme['instance_host']) && isset($plateforme['id'])) {
            $mappedPseudoId = $this->pseudoIdMappingService->getMappedPseudoId((int)$plateforme['id'], $plateforme['instance_host']);
            if ($mappedPseudoId) {
                $plateforme['pseudoId'] = $mappedPseudoId;
            }
        }
        return $plateforme;
    }

    public function getAllPlateformesForAdmin(): array
    {
        // Plateformes locales
        $plateformesLocales = $this->em->getRepository(Plateforme::class)->findAll();
        $data = [];
        foreach ($plateformesLocales as $plateforme) {
            $data[] = [
                'id' => $plateforme->getId(),
                'nomOfficiel' => $plateforme->getLastHistorique()?->getNomOfficiel() ?? 'N/A',
                'pseudoId' => $plateforme->getPseudoId(),
            ];
        }

        // Plateformes distantes/moissonnées - sans vérification de permissions pour l'admin
        $moissonnage = $this->harvesterService->getPlateformesHarvesterPourAdmin();
        $plateformesDistantes = $moissonnage['plateformes'] ?? [];

        foreach ($plateformesDistantes as $plateforme) {
            if (is_array($plateforme)) {
                $plateforme = $this->applyPseudoIdOverrideToRemotePlatform($plateforme);
                $data[] = [
                    'id' => $plateforme['id'],
                    'nomOfficiel' => $plateforme['dernier_historique']['nom_officiel'] ?? 'N/A',
                    'pseudoId' => $plateforme['pseudoId'] ?? null,
                    'instance_host' => $plateforme['instance_host'] ?? null,
                ];
            }
        }

        return $data;
    }

    public function getLocalPlateformeParPage(int $page, ?string $search, ?array $tags): array
    {
        if ($this->security->getUser() === null) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.authentification_requise'));
        }

        $offset = ($page - 1) * self::PLATEFORME_PAR_PAGE;

        $conn = $this->em->getConnection();

        // Récupérer les IDs des plateformes locales selon la recherche
        $idsQb = $conn->createQueryBuilder();
        $idsQb
            ->select('p.id AS plateforme_id', 'ph.nom_officiel AS tri_nom_officiel')
            ->from('plateforme', 'p')
            ->innerJoin('p', 'plateforme_historique', 'ph', 'ph.plateforme_id = p.id')
            ->leftJoin('ph', 'plateforme_historique_personnel', 'pp', 'pp.plateforme_historique_id = ph.id')
            ->leftJoin('pp', 'utilisateur', 'u', 'u.id = pp.utilisateur_id')
            ->leftJoin('p', 'plateforme_tags', 'pt', 'pt.plateforme_id = p.id')
            ->where('ph.annee = (SELECT MAX(ph2.annee) FROM plateforme_historique ph2 WHERE ph2.plateforme_id = p.id)');

        if ($tags) {
            $idsQb->andWhere('pt.tag_id IN (:tags)');
            $idsQb->setParameter('tags', $tags, ArrayParameterType::INTEGER);
        }

        if ($search) {
            $idsQb->andWhere('(
                ph.nom_officiel ILIKE :search
                OR ph.forme_developpee_nom_officiel ILIKE :search
                OR (
                    (
                        u.prenom ILIKE :search
                        OR u.nom ILIKE :search
                        OR u.email ILIKE :search
                    )
                    AND (
                        pp.responsable_scientifique = true
                        OR pp.responsable_technique = true
                    )
                OR p.pseudo_id ILIKE :search
                )
            )');
            $idsQb->setParameter('search', '%' . $search . '%');
        }

        $idsQb
            ->groupBy('p.id, ph.nom_officiel')
            ->orderBy('ph.nom_officiel', 'ASC');

        $idRows = $idsQb->executeQuery()->fetchAllAssociative();
        $plateformeIds = array_map(static fn(array $row): int => (int) $row['plateforme_id'], $idRows);

        // Charger les entités candidates puis appliquer le voter LIRE
        $plateformesAutorisees = [];
        if ($plateformeIds !== []) {
            $plateformesCandidates = $this->em->getRepository(Plateforme::class)->findBy(['id' => $plateformeIds]);

            // Conserver l'ordre défini par la requête IDs
            $ordreParId = array_flip($plateformeIds);
            usort(
                $plateformesCandidates,
                static fn(Plateforme $a, Plateforme $b): int => ($ordreParId[$a->getId()] ?? PHP_INT_MAX) <=> ($ordreParId[$b->getId()] ?? PHP_INT_MAX)
            );

            $plateformesAutorisees = array_values(array_filter(
                $plateformesCandidates,
                fn(Plateforme $plateforme): bool => $this->security->isGranted(PlateformeVoter::LIRE, $plateforme)
            ));
        }

        // Paginer
        $total = count($plateformesAutorisees);
        $plateformes = array_slice($plateformesAutorisees, $offset, self::PLATEFORME_PAR_PAGE);

        foreach ($plateformes as $plateforme) {
            $plateforme->setPourcentageRemplissage($this->getPlateformePourcentage($plateforme->getLastHistorique()));
            if ($this->security->isGranted(PlateformeVoter::READONLY, $plateforme)) {
                $plateforme->setReadonly(true);
            } else {
                $plateforme->setReadonly(false);
            }

            $ayantAcces = $this->em->getRepository(Utilisateur::class)->findUserAyantAccesPlateforme($plateforme);
            $plateforme->setAyantAcces($ayantAcces);
        }

        $tags = $this->getTagsCentrauxOuNull();

        // Compter combien de plateformes sont associées à chaque tag pour l'utilisateur courant
        $tagsExport = [];
        foreach ($tags ?? [] as $tag) {
            $plateformesAvecTag = $this->getPlateformeAuxTags([$tag['id']]);
            $plateformesVisibles = array_filter(
                $plateformesAvecTag,
                fn(PlateformeTags $association): bool => $association->getPlateforme()->getLastHistorique() !== null
                    && $this->security->isGranted(PlateformeVoter::LIRE, $association->getPlateforme())
            );

            if (count($plateformesVisibles) === 0) {
                continue;
            }

            $tagsExport[] = [
                'id' => $tag["id"],
                'nom' => $tag["nom"],
                'nombre_plateformes' => count($plateformesVisibles),
            ];
        }

        return [
            'plateformes' => $plateformes,
            'page' => $page,
            'pages_total' => ceil($total / self::PLATEFORME_PAR_PAGE),
            'total' => $total,
            'instances_indisponibles' => [],
            'tags_export' => $this->tagService->getUtilisateurTags($this->security->getUser()),
            'unites_export' => $this->uniteService->getUtilisateurUnites($this->security->getUser()),
            'tags_disponibles' => $tags !== null,
            'filtres' => $tagsExport
        ];
    }

    /** Sans le service central, la liste reste utilisable mais sans filtres par tag. */
    private function getTagsCentrauxOuNull(): ?array
    {
        try {
            return $this->tagService->getTags();
        } catch (ServiceUnavailableHttpException) {
            return null;
        }
    }
}
