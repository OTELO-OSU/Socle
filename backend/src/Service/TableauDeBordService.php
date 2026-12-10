<?php

namespace App\Service;

use App\Entity\Instrument;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Entity\PlateformeHistoriquePersonnel;
use App\Entity\PlateformeTags;
use App\Entity\TableauDeBord\TdbEnqueteReponse;
use App\Entity\TableauDeBord\TdbEquipementComplement;
use App\Entity\TableauDeBord\TdbImport;
use App\Entity\TableauDeBord\TdbPersonnelComplement;
use App\Entity\TableauDeBord\TdbPlateformeAttribut;
use App\Entity\Utilisateur;
use App\Security\Voter\PlateformeVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Construit le jeu de données « à plat » utilisé par les tableaux de bord.
 *
 * Les données renvoyées sont limitées aux plateformes que l'utilisateur a le droit de lire (voter LIRE),
 * ce qui permet au frontend de faire tous les croisements et filtres en mémoire, comme Power BI.
 * Les plateformes des instances moissonnées sont ajoutées par TableauDeBordMoissonnageService,
 * avec les mêmes règles d'accès que la liste des plateformes (tags de l'utilisateur).
 */
class TableauDeBordService
{
    /** Le coût saisi dans Socle est en k€ (formulaire « Coût (k€) »). */
    private const COUT_MULTIPLICATEUR = 1000;

    /** Version du format renvoyé par /hmt/tableau-de-bord, vérifiée par l'instance qui moissonne. */
    public const VERSION_MOISSONNAGE = 1;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly TagService $tagService,
        private readonly HarvesterService $harvesterService,
        private readonly TableauDeBordMoissonnageService $moissonnage,
    ) {}

    /**
     * @param bool $avecMoissonnees false : n'interroge pas les instances moissonnées (affichage plus rapide).
     */
    public function getDonnees(?int $annee = null, bool $avecMoissonnees = true): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof Utilisateur) {
            throw new UnauthorizedHttpException('Bearer', 'Authentification requise.');
        }
        $estDirection = $this->estDirection($user);

        $lisibles = [];
        /** @var Plateforme $plateforme */
        foreach ($this->em->getRepository(Plateforme::class)->findAll() as $plateforme) {
            if ($plateforme->getPlateformeHistoriques()->isEmpty() || $plateforme->getLastHistorique() === null) {
                continue;
            }
            if ($this->security->isGranted(PlateformeVoter::LIRE, $plateforme)) {
                $lisibles[] = $plateforme;
            }
        }

        $donnees = $this->construire($lisibles, $annee, $estDirection);
        $annees = [];
        foreach ($donnees['anneesParPlateforme'] as $anneesPlateforme) {
            foreach ($anneesPlateforme as $a) {
                $annees[$a] = true;
            }
        }

        $moissonnage = $this->moissonnage->getDonnees($annee, $avecMoissonnees);
        foreach ($moissonnage['annees'] as $a) {
            $annees[$a] = true;
        }
        krsort($annees);

        return [
            'meta' => [
                'annee' => $annee,
                'annees' => array_keys($annees),
                'donneesRhSensibles' => $estDirection,
                'imports' => $this->getImports(),
                'genereLe' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                'moissonnage' => [
                    'inclus' => $avecMoissonnees,
                    'instances' => $moissonnage['instances'],
                ],
            ],
            'plateformes' => array_merge($donnees['plateformes'], $moissonnage['plateformes']),
            'equipements' => array_merge($donnees['equipements'], $moissonnage['equipements']),
            'personnels' => array_merge($donnees['personnels'], $moissonnage['personnels']),
            'enquetes' => array_merge($donnees['enquetes'], $moissonnage['enquetes']),
        ];
    }

    /**
     * Données exposées à une autre instance Socle qui moissonne celle-ci (point d'accès /hmt/tableau-de-bord).
     *
     * Périmètre : les plateformes portant un tag du compte machine, comme /hmt/plateformes.
     * Ni genre ni âge (données RH sensibles), ni réponses d'enquête non rattachées à une plateforme.
     * L'instance qui moissonne refiltre ensuite selon les droits de son utilisateur (tagsIds).
     */
    public function getDonneesPourMachine(string $clientId, string $clientSecret, ?int $annee = null): array
    {
        $machine = $this->harvesterService->getUtilisateurMachine($clientId, $clientSecret);
        $tagsMachine = [];
        foreach ($machine->getUtilisateur()?->getUtilisateurTags() ?? [] as $tag) {
            $tagsMachine[] = $tag->getTagId();
        }

        $plateformes = [];
        if ($tagsMachine !== []) {
            /** @var PlateformeTags $association */
            foreach ($this->em->getRepository(PlateformeTags::class)->findBy(['tagId' => $tagsMachine]) as $association) {
                $plateforme = $association->getPlateforme();
                if ($plateforme->getLastHistorique() !== null) {
                    $plateformes[$plateforme->getId()] = $plateforme;
                }
            }
        }

        $donnees = $this->construire(array_values($plateformes), $annee, false);
        $tagsIds = [];
        foreach ($plateformes as $id => $plateforme) {
            $tagsIds[$id] = array_values(array_unique($plateforme->getPlateformeTagsId()));
        }
        foreach ($donnees['plateformes'] as &$ligne) {
            $ligne['tagsIds'] = $tagsIds[$ligne['id']] ?? [];
        }
        unset($ligne);

        $plateformesAnnees = [];
        foreach ($donnees['anneesParPlateforme'] as $id => $annees) {
            $plateformesAnnees[] = ['id' => $id, 'tagsIds' => $tagsIds[$id] ?? [], 'annees' => $annees];
        }

        return [
            'version' => self::VERSION_MOISSONNAGE,
            'annee' => $annee,
            // Années saisies et tags de chaque plateforme du périmètre, y compris celles sans données pour l'année demandée
            'plateformesAnnees' => $plateformesAnnees,
            'plateformes' => $donnees['plateformes'],
            'equipements' => $donnees['equipements'],
            'personnels' => $donnees['personnels'],
            'enquetes' => $donnees['enquetes'],
        ];
    }

    /**
     * Construit les lignes des tableaux de bord pour un ensemble de plateformes déjà autorisées.
     *
     * @param Plateforme[] $plateformes
     * @return array{anneesParPlateforme: array<int, list<int>>, plateformes: list<array>, equipements: list<array>, personnels: list<array>, enquetes: list<array>}
     */
    private function construire(array $plateformes, ?int $annee, bool $estDirection): array
    {
        $tagsNoms = $this->getNomsTags();
        $anneesParPlateforme = [];
        $historiques = [];
        foreach ($plateformes as $plateforme) {
            $annees = [];
            foreach ($plateforme->getPlateformeHistoriques() as $h) {
                if ($h->getAnnee() !== null) {
                    $annees[$h->getAnnee()] = true;
                }
            }
            $anneesParPlateforme[$plateforme->getId()] = array_keys($annees);
            $historique = $annee === null ? $plateforme->getLastHistorique() : $this->getHistoriqueAnnee($plateforme, $annee);
            if ($historique !== null) {
                $historiques[$plateforme->getId()] = $historique;
            }
        }

        $attributs = $this->getAttributsParPlateforme(array_keys($historiques));
        $complementsEquipement = $historiques === [] ? [] : $this->getComplementsEquipement();
        $complementsPersonnel = $estDirection && $historiques !== [] ? $this->getComplementsPersonnel() : [];

        $lignesPlateformes = [];
        $equipements = [];
        $personnels = [];
        foreach ($historiques as $plateformeId => $h) {
            $lignesPlateformes[] = $this->normaliserPlateforme($h, $attributs[$plateformeId] ?? [], $tagsNoms);
            foreach ($h->getInstruments() as $instrument) {
                if ($instrument->isFutur()) {
                    continue;
                }
                // Instrument pas encore enregistré (id null) : pas de complément ; PHP 8.5 refuse null comme clé de tableau
                $idInstrument = $instrument->getId();
                $complement = $idInstrument === null ? null : ($complementsEquipement[$idInstrument] ?? null);
                $equipements[] = $this->normaliserEquipement($plateformeId, $instrument, $complement);
            }
            foreach ($h->getPlateformeHistoriquePersonnels() as $personnel) {
                if ($personnel->getUtilisateur() === null) {
                    continue;
                }
                $personnels[] = $this->normaliserPersonnel($plateformeId, $h->getAnnee(), $personnel, $complementsPersonnel, $estDirection);
            }
        }

        return [
            'anneesParPlateforme' => $anneesParPlateforme,
            'plateformes' => $lignesPlateformes,
            'equipements' => $equipements,
            'personnels' => $personnels,
            'enquetes' => $this->getEnquetes(array_keys($historiques), $estDirection),
        ];
    }

    /** Administrateurs et direction d'OSU : seuls profils qui voient le genre et l'âge, et les réponses d'enquête non rattachées. */
    public function estDirection(Utilisateur $user): bool
    {
        return \count(array_intersect($user->getRoles(), ['ROLE_ADMIN', 'ROLE_DIR_OSU', 'ROLE_DIR_OSU_DELEGUE'])) > 0;
    }

    public function getImports(): array
    {
        $imports = [];
        foreach ($this->em->getRepository(TdbImport::class)->findAll() as $import) {
            $imports[$import->getType()] = [
                'date' => $import->getDate()->format(\DATE_ATOM),
                'fichier' => $import->getFichier(),
                'lignesImportees' => $import->getLignesImportees(),
                'lignesIgnorees' => $import->getLignesIgnorees(),
                'erreurs' => $import->getErreurs(),
            ];
        }

        return $imports;
    }

    private function getHistoriqueAnnee(Plateforme $plateforme, int $annee): ?PlateformeHistorique
    {
        foreach ($plateforme->getPlateformeHistoriques() as $h) {
            if ($h->getAnnee() === $annee) {
                return $h;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private function getNomsTags(): array
    {
        try {
            $noms = [];
            foreach ($this->tagService->getTags() as $tag) {
                if (isset($tag['id'], $tag['nom'])) {
                    $noms[(int) $tag['id']] = (string) $tag['nom'];
                }
            }

            return $noms;
        } catch (\Throwable) {
            // Référentiel central injoignable : on affichera « Tag n°X »
            return [];
        }
    }

    /** @return array<int, TdbPlateformeAttribut[]> */
    private function getAttributsParPlateforme(array $plateformeIds): array
    {
        if ($plateformeIds === []) {
            return [];
        }
        $parPlateforme = [];
        $attributs = $this->em->getRepository(TdbPlateformeAttribut::class)->findBy(['plateforme' => $plateformeIds]);
        foreach ($attributs as $attribut) {
            $parPlateforme[$attribut->getPlateforme()->getId()][] = $attribut;
        }

        return $parPlateforme;
    }

    /** @return array<int, TdbEquipementComplement> */
    private function getComplementsEquipement(): array
    {
        $complements = [];
        foreach ($this->em->getRepository(TdbEquipementComplement::class)->findAll() as $c) {
            $complements[$c->getInstrument()->getId()] = $c;
        }

        return $complements;
    }

    /** @return array<int, TdbPersonnelComplement> */
    private function getComplementsPersonnel(): array
    {
        $complements = [];
        foreach ($this->em->getRepository(TdbPersonnelComplement::class)->findAll() as $c) {
            $complements[$c->getUtilisateur()->getId()] = $c;
        }

        return $complements;
    }

    /** @param TdbPlateformeAttribut[] $attributs */
    private function normaliserPlateforme(PlateformeHistorique $h, array $attributs, array $tagsNoms): array
    {
        $plateforme = $h->getPlateforme();
        $labo = $h->getLaboratoireOperateur();

        $reseaux = [];
        $observatoires = [];
        $labellisations = [];
        foreach ($attributs as $a) {
            if ($a->getReseau()) {
                $reseaux[] = $a->getReseau();
            }
            if ($a->getObservatoireType() || $a->getObservatoire()) {
                $observatoires[] = ['type' => $a->getObservatoireType() ?? 'Non précisé', 'nom' => $a->getObservatoire() ?? $a->getObservatoireType()];
            }
            if ($a->getLabellisationType() || $a->getLabellisation()) {
                $labellisations[] = ['type' => $a->getLabellisationType() ?? 'Non précisé', 'nom' => $a->getLabellisation() ?? $a->getLabellisationType()];
            }
        }
        // Labellisation qualité saisie dans Socle
        if ($h->isLabellisationQualite() && $h->getNomLabellisationQualite()) {
            $labellisations[] = ['type' => 'Labellisation qualité', 'nom' => $h->getNomLabellisationQualite()];
        }

        $tags = [];
        foreach ($plateforme->getPlateformeTags() as $pt) {
            $tags[] = $tagsNoms[$pt->getTagId()] ?? ('Tag n°' . $pt->getTagId());
        }

        return [
            'id' => $plateforme->getId(),
            // null : plateforme de cette instance ; sinon nom d'hôte de l'instance moissonnée
            'instance' => null,
            'nom' => $h->getNomOfficiel() ?: ('Plateforme n°' . $plateforme->getId()),
            'nomLong' => $h->getFormeDeveloppeeNomOfficiel(),
            'annee' => $h->getAnnee(),
            'brouillon' => (bool) $h->isBrouillon(),
            'unite' => $labo ? ($labo->getAcronyme() ?: $labo->getNom()) : 'Non renseignée',
            'uniteId' => $labo?->getId(),
            'ville' => $h->getVille()?->getNom(),
            'instrumentNational' => $plateforme->isInstrumentNational(),
            'remplissage' => $plateforme->getPourcentageRemplissage(),
            'tags' => array_values(array_unique($tags)),
            'reseaux' => array_values(array_unique($reseaux)),
            'observatoires' => $observatoires,
            'labellisations' => $labellisations,
            'utilisation' => [
                'equipeOperante' => $h->getUtilisationEquipeOperanteTaux(),
                'collaborationInterne' => $h->getUtilisationCollaborationInterneTaux(),
                'collaborationExterne' => $h->getUtilisationCollaborationExterneTaux(),
                'prestation' => $h->getUtilisationPrestationServiceTaux(),
            ],
        ];
    }

    private function normaliserEquipement(int $plateformeId, Instrument $i, ?TdbEquipementComplement $c): array
    {
        $financeurs = [];
        foreach ($i->getFinancementInstruments() as $f) {
            $entite = $f->getFinanceur();
            if ($entite) {
                $financeurs[] = $entite->getAcronyme() ?: $entite->getNom();
            }
        }

        return [
            'id' => $i->getId(),
            'plateformeId' => $plateformeId,
            'nom' => $i->getNom(),
            'marque' => $i->getMarque() ? trim($i->getMarque()) : null,
            'modele' => $i->getModele(),
            'annee' => $i->getAnneeAcquisition(),
            'nombre' => $i->getNombre() ?? 1,
            'cout' => $i->getCout() !== null ? round($i->getCout() * self::COUT_MULTIPLICATEUR, 2) : null,
            'financeurs' => array_values(array_unique(array_filter($financeurs))),
            'modeAcces' => $c?->getModeAcces(),
            'critique' => $c?->isCritique(),
            'origine' => $c?->getOrigine(),
            'cper' => $c?->isCper(),
        ];
    }

    /** @param array<int, TdbPersonnelComplement> $complements */
    private function normaliserPersonnel(int $plateformeId, ?int $annee, PlateformeHistoriquePersonnel $p, array $complements, bool $estDirection): array
    {
        $u = $p->getUtilisateur();
        $employeur = $u->getEmployeur();
        $corps = $u->getCorps();
        $baps = [];
        foreach ($u->getBaps() as $bap) {
            $baps[] = $bap->getLettre();
        }
        $emploiType = $u->getEmploiTypes()->first() ?: null;

        $statut = $u->getTypeContrat()?->getNom();
        if ($u->isDoctorant()) {
            $statut = 'Doctorant';
        }

        $genre = null;
        $age = null;
        if ($estDirection && isset($complements[$u->getId()])) {
            $c = $complements[$u->getId()];
            $genre = $c->getGenre();
            if ($c->getAnneeNaissance()) {
                $age = ($annee ?? (int) date('Y')) - $c->getAnneeNaissance();
            }
        }

        return [
            // identifiant technique (non nominatif) pour compter les personnes distinctes
            'personne' => $u->getId(),
            'plateformeId' => $plateformeId,
            'etp' => $p->getQuotite() !== null ? round($p->getQuotite() / 100, 2) : null,
            'statut' => $statut,
            'corps' => $corps ? ($corps->getAcronyme() ?: $corps->getNom()) : null,
            'bap' => $baps[0] ?? null,
            'emploiType' => $emploiType?->getNom() !== null ? trim($emploiType->getNom()) : null,
            'employeur' => $employeur ? ($employeur->getAcronyme() ?: $employeur->getNom()) : null,
            'unite' => $u->getUnite() ? ($u->getUnite()->getAcronyme() ?: $u->getUnite()->getNom()) : null,
            'genre' => $genre,
            'age' => $age,
        ];
    }

    private function getEnquetes(array $plateformeIds, bool $estDirection): array
    {
        $lignes = [];
        $autorisees = array_flip($plateformeIds);
        foreach ($this->em->getRepository(TdbEnqueteReponse::class)->findAll() as $r) {
            $plateformeId = $r->getPlateforme()?->getId();
            if ($plateformeId !== null && !isset($autorisees[$plateformeId])) {
                continue;
            }
            if ($plateformeId === null && !$estDirection) {
                continue;
            }
            $lignes[] = [
                'enquete' => $r->getEnquete(),
                'reponse' => $r->getIdReponse(),
                'laboratoire' => $r->getLaboratoire(),
                'equipe' => $r->getEquipe(),
                'profil' => $r->getProfil(),
                'statut' => $r->getStatut(),
                'observatoire' => $r->getObservatoire(),
                'plateformeId' => $plateformeId,
                'plateforme' => $r->getPlateformeLibelle(),
                'typeUtilisateur' => $r->getTypeUtilisateur(),
                'commentaire' => $r->getCommentaire(),
            ];
        }

        return $lignes;
    }
}
