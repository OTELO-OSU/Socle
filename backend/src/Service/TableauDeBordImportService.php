<?php

namespace App\Service;

use App\Entity\Instrument;
use App\Entity\Plateforme;
use App\Entity\TableauDeBord\TdbEnqueteReponse;
use App\Entity\TableauDeBord\TdbEquipementComplement;
use App\Entity\TableauDeBord\TdbImport;
use App\Entity\TableauDeBord\TdbPersonnelComplement;
use App\Entity\TableauDeBord\TdbPlateformeAttribut;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Import des données complémentaires des tableaux de bord (CSV ou XLSX).
 * Chaque import remplace intégralement les données du même type.
 */
class TableauDeBordImportService
{
    public const TYPES = ['plateformes', 'personnels', 'equipements', 'enquetes'];

    private const TAILLE_MAX = 5 * 1024 * 1024;
    private const ERREURS_MAX = 100;

    /** Longueur maximale stockée par colonne (les autres colonnes texte sont limitées à 255 caractères). */
    private const LONGUEURS = ['profil' => 100, 'statut' => 100, 'mode_acces' => 100, 'origine' => 100, 'type_utilisateur' => 50, 'enquete' => 100, 'id_reponse' => 100, 'commentaire' => 5000];

    /** Colonnes de chaque modèle de fichier (la première ligne du fichier doit contenir ces en-têtes). */
    public const COLONNES = [
        'plateformes' => ['plateforme', 'reseau', 'observatoire_type', 'observatoire', 'labellisation_type', 'labellisation'],
        'personnels' => ['email', 'genre', 'annee_naissance'],
        'equipements' => ['equipement_id', 'plateforme', 'nom_equipement', 'mode_acces', 'critique', 'origine', 'cper'],
        'enquetes' => ['enquete', 'id_reponse', 'laboratoire', 'equipe', 'profil', 'statut', 'observatoire', 'plateforme', 'type_utilisateur', 'commentaire'],
    ];

    private const EXEMPLES = [
        'plateformes' => ['COMAX', 'Développement instrumental', 'Observatoire OTELo', 'MORIS', 'Labellisation nationale', 'Plateforme CNRS'],
        'personnels' => ['prenom.nom@univ-lorraine.fr', 'F', '1980'],
        'equipements' => ['123', '', '', '2) Utilisation encadrée', 'oui', 'Commercial', 'non'],
        'enquetes' => ['utilisateurs-2026', 'R001', 'LIEC', 'LIEC-EcoSe', 'C/EC', 'Permanent', '', 'COMAX', 'Fréquent', ''],
    ];

    /** Synonymes d'en-têtes acceptés (après normalisation). */
    private const ALIAS = [
        'nom_plateforme' => 'plateforme',
        'plateforme_plateau_pole' => 'plateforme',
        'id_plateforme' => 'plateforme',
        'reseau_otelo' => 'reseau',
        'mail' => 'email',
        'courriel' => 'email',
        'sexe' => 'genre',
        'annee_de_naissance' => 'annee_naissance',
        'id_equipement' => 'equipement_id',
        'acces_a_l_equipement' => 'mode_acces',
        'equipement_critique' => 'critique',
        'equipement_critique_oui_non' => 'critique',
        'commercial_ou_fait_maison' => 'origine',
        'id_de_la_reponse' => 'id_reponse',
        'quel_est_votre_observatoire' => 'observatoire',
        'corps' => 'profil',
        'equipes_themes_axes' => 'equipe',
        'type_d_utilisateur' => 'type_utilisateur',
    ];

    /** @var array<string, Plateforme>|null */
    private ?array $indexPlateformes = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
    ) {}

    public function verifierAdmin(): void
    {
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedHttpException('Réservé aux administrateurs.');
        }
    }

    public function verifierType(string $type): void
    {
        if (!\in_array($type, self::TYPES, true)) {
            throw new BadRequestHttpException('Type d\'import inconnu : ' . $type);
        }
    }

    /** Modèle CSV (séparateur « ; », UTF-8 avec BOM pour Excel). */
    public function getModele(string $type): string
    {
        $this->verifierAdmin();
        $this->verifierType($type);
        $lignes = [self::COLONNES[$type], self::EXEMPLES[$type]];
        $csv = "\u{FEFF}";
        foreach ($lignes as $ligne) {
            $csv .= implode(';', array_map(fn($v) => str_contains($v, ';') || str_contains($v, '"') ? '"' . str_replace('"', '""', $v) . '"' : $v, $ligne)) . "\r\n";
        }

        return $csv;
    }

    public function vider(string $type): void
    {
        $this->verifierAdmin();
        $this->verifierType($type);
        $this->em->wrapInTransaction(function () use ($type) {
            $this->em->createQuery('DELETE FROM ' . $this->getClasse($type) . ' e')->execute();
            $import = $this->em->find(TdbImport::class, $type);
            if ($import) {
                $this->em->remove($import);
            }
        });
    }

    /**
     * @param bool $simulation si vrai, l'import est entièrement annulé à la fin : on obtient seulement le rapport
     */
    public function importer(string $type, ?UploadedFile $fichier, bool $simulation = false): array
    {
        $this->verifierAdmin();
        $this->verifierType($type);
        $lignes = $this->lireFichier($fichier);

        $entetes = array_map(fn($e) => $this->normaliserEntete((string) $e), array_shift($lignes) ?? []);
        $manquantes = array_diff($this->colonnesObligatoires($type), $entetes);
        if ($manquantes) {
            throw new BadRequestHttpException('Colonne(s) obligatoire(s) absente(s) : ' . implode(', ', $manquantes) . '. Téléchargez le modèle pour voir le format attendu.');
        }

        $erreurs = [];
        $importees = 0;
        $ignorees = 0;
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();
        try {
            $this->em->createQuery('DELETE FROM ' . $this->getClasse($type) . ' e')->execute();
            $dejaVus = [];
            foreach ($lignes as $i => $valeurs) {
                $numero = $i + 2; // ligne 1 = en-têtes
                $ligne = [];
                foreach ($entetes as $j => $cle) {
                    if ($cle !== '' && !\array_key_exists($cle, $ligne)) {
                        $valeur = $this->nettoyer($valeurs[$j] ?? null);
                        $ligne[$cle] = $valeur === null ? null : mb_substr($valeur, 0, self::LONGUEURS[$cle] ?? 255);
                    }
                }
                if (array_filter($ligne, fn($v) => $v !== null) === []) {
                    continue; // ligne vide
                }
                try {
                    $entite = match ($type) {
                        'plateformes' => $this->lignePlateforme($ligne),
                        'personnels' => $this->lignePersonnel($ligne, $dejaVus),
                        'equipements' => $this->ligneEquipement($ligne, $dejaVus),
                        'enquetes' => $this->ligneEnquete($ligne),
                    };
                    $this->em->persist($entite);
                    $importees++;
                } catch (\InvalidArgumentException $e) {
                    $ignorees++;
                    if (\count($erreurs) < self::ERREURS_MAX) {
                        $erreurs[] = ['ligne' => $numero, 'message' => $e->getMessage()];
                    }
                }
            }

            if ($simulation) {
                $connexion->rollBack();
                $this->em->clear();
            } else {
                $import = $this->em->find(TdbImport::class, $type) ?? new TdbImport($type);
                $import->setDate(new \DateTimeImmutable())
                    ->setFichier(mb_substr((string) $fichier?->getClientOriginalName(), 0, 255))
                    ->setLignesImportees($importees)
                    ->setLignesIgnorees($ignorees)
                    ->setErreurs($erreurs);
                $this->em->persist($import);
                $this->em->flush();
                $connexion->commit();
            }
        } catch (\Throwable $e) {
            if ($connexion->isTransactionActive()) {
                $connexion->rollBack();
            }
            $this->em->clear();
            $this->logger->error('Import tableau de bord ' . $type . ' : ' . $e->getMessage());
            throw new BadRequestHttpException('Import impossible : ' . ($e instanceof BadRequestHttpException ? $e->getMessage() : 'erreur lors de l\'enregistrement des données.'));
        }

        return ['type' => $type, 'simulation' => $simulation, 'lignesImportees' => $importees, 'lignesIgnorees' => $ignorees, 'erreurs' => $erreurs];
    }

    private function getClasse(string $type): string
    {
        return match ($type) {
            'plateformes' => TdbPlateformeAttribut::class,
            'personnels' => TdbPersonnelComplement::class,
            'equipements' => TdbEquipementComplement::class,
            'enquetes' => TdbEnqueteReponse::class,
        };
    }

    private function colonnesObligatoires(string $type): array
    {
        return match ($type) {
            'plateformes' => ['plateforme'],
            'personnels' => ['email'],
            'equipements' => [],
            'enquetes' => ['id_reponse'],
        };
    }

    /** @return array<int, array<int, mixed>> */
    private function lireFichier(?UploadedFile $fichier): array
    {
        if (!$fichier || !$fichier->isValid()) {
            throw new BadRequestHttpException('Aucun fichier valide reçu.');
        }
        if ($fichier->getSize() > self::TAILLE_MAX) {
            throw new BadRequestHttpException('Fichier trop volumineux (5 Mo maximum).');
        }
        $extension = strtolower(pathinfo($fichier->getClientOriginalName(), PATHINFO_EXTENSION));
        if ($extension === 'csv' || $extension === 'txt') {
            $reader = new Csv();
            $reader->setInputEncoding(Csv::GUESS_ENCODING);
            $reader->setDelimiter(null);
        } elseif ($extension === 'xlsx') {
            $reader = new Xlsx();
        } else {
            throw new BadRequestHttpException('Format non pris en charge : utilisez un fichier .csv ou .xlsx.');
        }
        $reader->setReadDataOnly(true);
        try {
            $classeur = $reader->load($fichier->getPathname());
        } catch (\Throwable) {
            throw new BadRequestHttpException('Fichier illisible : vérifiez son format.');
        }

        // Pas d'évaluation des formules : on lit la valeur brute des cellules
        return $classeur->getActiveSheet()->toArray(null, false, false, false);
    }

    public function normaliserEntete(string $entete): string
    {
        $cle = $this->normaliser(preg_replace('/^\x{FEFF}/u', '', $entete));
        $cle = trim(preg_replace('/[^a-z0-9]+/', '_', $cle), '_');

        return self::ALIAS[$cle] ?? $cle;
    }

    private function normaliser(?string $texte): string
    {
        $texte = mb_strtolower(trim((string) $texte));
        $translit = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC');

        return $translit ? $translit->transliterate($texte) : $texte;
    }

    private function nettoyer(mixed $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        if (\is_float($valeur) && floor($valeur) === $valeur) {
            $valeur = (int) $valeur;
        }
        $texte = trim((string) $valeur);

        return $texte === '' ? null : mb_substr($texte, 0, 5000);
    }

    private function trouverPlateforme(?string $reference): ?Plateforme
    {
        if ($reference === null) {
            return null;
        }
        if ($this->indexPlateformes === null) {
            $this->indexPlateformes = [];
            foreach ($this->em->getRepository(Plateforme::class)->findAll() as $p) {
                $cles = [(string) $p->getId(), $p->getPseudoId()];
                foreach ($p->getPlateformeHistoriques() as $h) {
                    $cles[] = $h->getNomOfficiel();
                    $cles[] = $h->getFormeDeveloppeeNomOfficiel();
                }
                foreach (array_filter($cles) as $cle) {
                    $this->indexPlateformes[$this->normaliser($cle)] ??= $p;
                }
            }
        }
        // Tolère les libellés du type « PTF_CRPG-COMAX » utilisés dans certaines enquêtes
        $candidats = [$reference, preg_replace('/^ptf[_\s-]*/i', '', $reference)];
        $candidats[] = preg_replace('/^[^-]+-\s*/', '', end($candidats));
        foreach ($candidats as $candidat) {
            $plateforme = $this->indexPlateformes[$this->normaliser($candidat)] ?? null;
            if ($plateforme) {
                return $plateforme;
            }
        }

        return null;
    }

    private function booleen(?string $valeur, string $colonne): ?bool
    {
        if ($valeur === null) {
            return null;
        }

        return match ($this->normaliser($valeur)) {
            'oui', 'o', 'yes', 'y', 'vrai', 'true', '1', 'x' => true,
            'non', 'n', 'no', 'faux', 'false', '0' => false,
            default => throw new \InvalidArgumentException("Valeur « $valeur » non reconnue pour $colonne (attendu : oui/non)."),
        };
    }

    private function lignePlateforme(array $l): TdbPlateformeAttribut
    {
        $plateforme = $this->trouverPlateforme($l['plateforme'] ?? null)
            ?? throw new \InvalidArgumentException('Plateforme « ' . ($l['plateforme'] ?? '') . ' » introuvable dans Socle.');

        return (new TdbPlateformeAttribut($plateforme))
            ->setReseau($l['reseau'] ?? null)
            ->setObservatoireType($l['observatoire_type'] ?? null)
            ->setObservatoire($l['observatoire'] ?? null)
            ->setLabellisationType($l['labellisation_type'] ?? null)
            ->setLabellisation($l['labellisation'] ?? null);
    }

    private function lignePersonnel(array $l, array &$dejaVus): TdbPersonnelComplement
    {
        $email = mb_strtolower((string) ($l['email'] ?? ''));
        /** @var Utilisateur|null $utilisateur */
        $utilisateur = $email !== '' ? $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => $email]) : null;
        if (!$utilisateur) {
            throw new \InvalidArgumentException("Aucun compte Socle pour l'adresse « $email ».");
        }
        if (isset($dejaVus['u' . $utilisateur->getId()])) {
            throw new \InvalidArgumentException("Adresse « $email » en double dans le fichier.");
        }
        $dejaVus['u' . $utilisateur->getId()] = true;

        $genre = null;
        if (isset($l['genre'])) {
            $genre = match ($this->normaliser($l['genre'])) {
                'f', 'femme', 'feminin' => 'F',
                'h', 'm', 'homme', 'masculin' => 'H',
                default => throw new \InvalidArgumentException('Genre « ' . $l['genre'] . ' » non reconnu (attendu : F ou H).'),
            };
        }
        $annee = null;
        if (isset($l['annee_naissance'])) {
            $annee = filter_var($l['annee_naissance'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1930, 'max_range' => (int) date('Y') - 14]]);
            if ($annee === false) {
                throw new \InvalidArgumentException('Année de naissance « ' . $l['annee_naissance'] . ' » invalide.');
            }
        }

        return (new TdbPersonnelComplement($utilisateur))->setGenre($genre)->setAnneeNaissance($annee);
    }

    private function ligneEquipement(array $l, array &$dejaVus): TdbEquipementComplement
    {
        $instrument = null;
        if (isset($l['equipement_id'])) {
            $id = filter_var($l['equipement_id'], FILTER_VALIDATE_INT);
            $instrument = $id ? $this->em->find(Instrument::class, $id) : null;
            if (!$instrument) {
                throw new \InvalidArgumentException('Équipement n°' . $l['equipement_id'] . ' introuvable dans Socle.');
            }
        } elseif (isset($l['plateforme'], $l['nom_equipement'])) {
            $plateforme = $this->trouverPlateforme($l['plateforme'])
                ?? throw new \InvalidArgumentException('Plateforme « ' . $l['plateforme'] . ' » introuvable dans Socle.');
            $nom = $this->normaliser($l['nom_equipement']);
            foreach ($plateforme->getLastHistorique()?->getInstruments() ?? [] as $candidat) {
                if (!$candidat->isFutur() && $this->normaliser($candidat->getNom()) === $nom) {
                    $instrument = $candidat;
                    break;
                }
            }
            if (!$instrument) {
                throw new \InvalidArgumentException('Équipement « ' . $l['nom_equipement'] . ' » introuvable sur la plateforme « ' . $l['plateforme'] . ' ».');
            }
        } else {
            throw new \InvalidArgumentException('Renseignez equipement_id, ou plateforme + nom_equipement.');
        }
        if (isset($dejaVus['i' . $instrument->getId()])) {
            throw new \InvalidArgumentException('Équipement n°' . $instrument->getId() . ' en double dans le fichier.');
        }
        $dejaVus['i' . $instrument->getId()] = true;

        return (new TdbEquipementComplement($instrument))
            ->setModeAcces($l['mode_acces'] ?? null)
            ->setCritique($this->booleen($l['critique'] ?? null, 'critique'))
            ->setOrigine($l['origine'] ?? null)
            ->setCper($this->booleen($l['cper'] ?? null, 'cper'));
    }

    private function ligneEnquete(array $l): TdbEnqueteReponse
    {
        if (!isset($l['id_reponse'])) {
            throw new \InvalidArgumentException('Identifiant de réponse manquant.');
        }
        $reponse = new TdbEnqueteReponse(mb_substr($l['enquete'] ?? 'enquete', 0, 100), mb_substr($l['id_reponse'], 0, 100));
        $plateforme = $this->trouverPlateforme($l['plateforme'] ?? null);

        return $reponse
            ->setLaboratoire($l['laboratoire'] ?? null)
            ->setEquipe($l['equipe'] ?? null)
            ->setProfil($l['profil'] ?? null)
            ->setStatut($l['statut'] ?? null)
            ->setObservatoire($l['observatoire'] ?? null)
            ->setPlateforme($plateforme)
            ->setPlateformeLibelle($plateforme?->getLastHistorique()?->getNomOfficiel() ?? ($l['plateforme'] ?? null))
            ->setTypeUtilisateur($l['type_utilisateur'] ?? null)
            ->setCommentaire($l['commentaire'] ?? null);
    }
}
