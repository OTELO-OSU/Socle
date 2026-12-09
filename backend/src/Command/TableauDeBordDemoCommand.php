<?php

namespace App\Command;

use App\Entity\Bap;
use App\Entity\Corps;
use App\Entity\EmploiType;
use App\Entity\Entite;
use App\Entity\FinancementInstrument;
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
use App\Entity\TypeContrat;
use App\Entity\Utilisateur;
use App\Entity\Ville;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Génère un jeu de données FICTIF pour essayer les tableaux de bord en local.
 * Refuse de s'exécuter si des plateformes existent déjà (sauf --force) : à réserver à une instance locale de test.
 */
#[AsCommand(
    name: 'app:tableau-de-bord:demo',
    description: 'Crée des plateformes, équipements, personnels et réponses d\'enquête fictifs pour les tableaux de bord (local uniquement)',
)]
class TableauDeBordDemoCommand extends Command
{
    private const PLATEFORMES = [
        'CRPG' => ['COMAX', 'Conception Réalisation Mécanique', 'Erosion expérimentale', 'Gaz rares', 'IRISS', 'LG-SIMS', 'MeMi', 'Paléomagnétisme', 'PLASSTAN', 'SARM', 'Service de broyage', 'Télédétection hyperspectrale', 'Tri Minéraux'],
        'GEORESSOURCES' => ['Datation K/Ar', 'DIMITRI', 'Géochimie organique', 'Atelier mécanique', 'HGM', 'LA/ICP-MS', 'Lithopréparation', 'Microthermométrie', 'Pétrophysique des réservoirs', 'PGM', 'SCMEM', 'STEVAL', 'Tomo X', 'Spectroscopies', 'Matériaux friables'],
        'LIEC' => ['Pôle de compétences en biologie', 'Pôle de compétences en chimie', 'Pôle de compétences en écotoxicologie', 'Pôle de compétences en physico-chimie', 'Pôle de compétences terrain', 'Pôle de compétences microscopie', 'Pôle de compétences isotopes', 'Serres - PePLor', 'Pôle de compétences analyses'],
        'LSE' => ['Atelier mesures sols', 'Préparation échantillons', 'Instrumentation de terrain', 'Équipements de laboratoire', 'Station expérimentale'],
        'OTELo' => ['Synthèse et Calcul'],
    ];

    /** --variante=distante : un autre OSU fictif, pour essayer les plateformes moissonnées avec une seconde instance locale. */
    private const PLATEFORMES_DISTANTES = [
        // Unités de l'OSUC (app:populate avec « OSUC »)
        'ISTO' => ['Microsonde électronique', 'Expérimentation haute pression', 'Géochimie isotopique', 'Laboratoire mobile'],
        'LPC2E' => ['Instrumentation spatiale', 'Mesures atmosphériques', 'Spectro-imagerie'],
        'CBM' => ['Résonance magnétique', 'Imagerie cellulaire', 'Spectrométrie de masse biologique'],
    ];
    private const EQUIPES = [
        'CRPG' => ['Cycles', 'Magmas', 'Tectonique', 'Cosmochimie'], 'GEORESSOURCES' => ['GRESTOCK', 'Hors équipe', 'Géochimie'],
        'LIEC' => ['CYBLES', 'EcoSe', 'EMMA', 'PhySI'], 'LSE' => ['Fonctionnement', 'Développement'],
    ];
    private const EQUIPES_DISTANTES = ['ISTO' => ['Magmas', 'Géodynamique'], 'LPC2E' => ['Plasmas', 'Atmosphère'], 'CBM' => ['Biophysique', 'Imagerie']];

    private const MARQUES = ['Thermo Fisher', 'Agilent', 'Bruker', 'Cameca', 'Zeiss', 'Malvern', 'Shimadzu', 'Retsch', 'Leica', 'Fait maison', 'Perkin Elmer', 'Mettler Toledo'];
    private const EQUIPEMENTS = ['Spectromètre de masse', 'Microscope électronique', 'Broyeur automatique', 'Four à moufle', 'Balance de précision', 'Centrifugeuse', 'Chromatographe', 'Diffractomètre', 'Autoclave', 'Étuve', 'Sonde multiparamètres', 'Laser d\'ablation', 'Presse hydraulique', 'Scie diamantée', 'Hotte aspirante', 'Préleveur automatique'];
    private const RESEAUX = ['ANATELo/Géochimie-physicochimie', 'Développement instrumental', 'Vivant'];
    private const OBSERVATOIRES = ['ACEV', 'HOMA', 'MORIS', 'O2', 'ORAGE', 'RMQSU'];
    private const LABELLISATIONS = [
        'Labellisation locale' => ['Plateforme Université de Lorraine'],
        'Labellisation nationale' => ['Plateforme CNRS', 'Infrastructure de recherche REGEF', 'IR ANAEE'],
        'Labellisation européenne' => ['EPOS'],
        'Labellisation internationale' => ['ISO 17025'],
    ];
    private const MODES_ACCES = ['1) Libre service', '2) Utilisation encadrée', '3) Utilisateur expert', '4) Personnel dédié'];
    private const PRENOMS = ['Camille', 'Dominique', 'Claude', 'Alex', 'Sacha', 'Morgan', 'Charlie', 'Lou', 'Noa', 'Eden', 'Andrea', 'Maxime'];
    private const NOMS = ['Martin', 'Bernard', 'Thomas', 'Petit', 'Robert', 'Richard', 'Durand', 'Dubois', 'Moreau', 'Laurent', 'Simon', 'Michel', 'Lefebvre', 'Leroy', 'Roux', 'David'];

    public function __construct(private readonly EntityManagerInterface $em, private readonly KernelInterface $kernel)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Créer les données même si des plateformes existent déjà')
            ->addOption('sans-complements', null, InputOption::VALUE_NONE, 'Ne pas charger les données complémentaires (pour tester l\'import des fichiers CSV générés)')
            ->addOption('variante', null, InputOption::VALUE_REQUIRED, '« distante » : autres unités et plateformes, pour simuler une seconde instance OSU moissonnée', 'locale')
            ->addOption('tag', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Identifiant de tag du référentiel central à poser sur chaque plateforme (option répétable)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $nbPlateformes = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM plateforme');
        if ($nbPlateformes > 0 && !$input->getOption('force')) {
            $io->error('La base contient déjà des plateformes : données de démonstration refusées (utilisez --force en connaissance de cause, jamais sur une instance réelle).');

            return Command::FAILURE;
        }
        $io->warning('Création de données FICTIVES (plateformes, agents demo.agentNNN@example.org, enquêtes) : à réserver à une instance locale de test.');

        $distante = $input->getOption('variante') === 'distante';
        if (!\in_array($input->getOption('variante'), ['locale', 'distante'], true)) {
            $io->error('--variante accepte « locale » ou « distante ».');

            return Command::FAILURE;
        }
        $tags = array_values(array_unique(array_map('intval', (array) $input->getOption('tag'))));
        $definitions = $distante ? self::PLATEFORMES_DISTANTES : self::PLATEFORMES;
        $equipes = $distante ? self::EQUIPES_DISTANTES : self::EQUIPES;
        $prefixeEmail = $distante ? 'demo.distant.agent' : 'demo.agent';

        mt_srand($distante ? 43 : 42);
        $annee = (int) date('Y');
        $labos = [];
        foreach ($this->em->getRepository(Entite::class)->findBy(['laboratoire' => true]) as $e) {
            $labos[mb_strtoupper((string) $e->getAcronyme())] = $e;
        }
        $corps = $this->em->getRepository(Corps::class)->findAll();
        $contrats = $this->em->getRepository(TypeContrat::class)->findAll();
        $baps = $this->em->getRepository(Bap::class)->findAll();
        $emploisTypes = $this->em->getRepository(EmploiType::class)->findAll();
        $villes = $this->em->getRepository(Ville::class)->findBy([], null, 20);
        $financeurs = $this->em->getRepository(Entite::class)->findBy(['laboratoire' => false], null, 40);
        if (!$labos || !$corps || !$contrats) {
            $io->error('Référentiels absents : lancez d\'abord « php bin/console app:populate ».');

            return Command::FAILURE;
        }

        $sansComplements = (bool) $input->getOption('sans-complements');
        $csv = ['plateformes' => [], 'equipements' => [], 'personnels' => [], 'enquetes' => []];
        $personnes = [];
        $plateformes = [];
        $nPersonne = 0;
        $nReponse = 0;

        foreach ($definitions as $acronyme => $noms) {
            $labo = $labos[mb_strtoupper($acronyme)] ?? reset($labos);
            foreach ($noms as $nom) {
                $p = (new Plateforme())->setInstrumentNational(mt_rand(1, 6) === 1);
                $p->setPourcentageRemplissage((float) mt_rand(40, 100));
                $this->em->persist($p);
                foreach ($tags as $tagId) {
                    $this->em->persist(new PlateformeTags($p, $tagId));
                }
                $plateformes[] = [$p, $nom];

                foreach ([$annee - 1, $annee] as $a) {
                    $h = (new PlateformeHistorique())
                        ->setAnnee($a)->setNomOfficiel($nom)->setBrouillon(false)
                        ->setLaboratoireOperateur($labo)
                        ->setVille($villes ? $villes[array_rand($villes)] : null);
                    $parts = $this->repartition(4);
                    $h->setUtilisationEquipeOperanteTaux($parts[0])->setUtilisationCollaborationInterneTaux($parts[1])
                        ->setUtilisationCollaborationExterneTaux($parts[2])->setUtilisationPrestationServiceTaux($parts[3]);
                    $p->addPlateformeHistorique($h);
                    $this->em->persist($h);

                    // Équipements (cout en k€ comme dans le formulaire Socle)
                    $nbEquipements = mt_rand(10, 70);
                    for ($k = 0; $k < $nbEquipements; $k++) {
                        $cout = round(exp(mt_rand(50, 560) / 100), 1); // ~1,6 k€ .. ~270 k€, distribution log
                        $i = (new Instrument())
                            ->setNom(self::EQUIPEMENTS[array_rand(self::EQUIPEMENTS)] . ' ' . ($k + 1))
                            ->setMarque(self::MARQUES[array_rand(self::MARQUES)])
                            ->setAnneeAcquisition(mt_rand(1990, $a))
                            ->setCout($cout)->setNombre(1)->setFutur(false);
                        $h->addInstrument($i);
                        $this->em->persist($i);
                        if ($financeurs && mt_rand(1, 3) > 1) {
                            $f = (new FinancementInstrument())->setFinanceur($financeurs[array_rand($financeurs)])->setTaux(100);
                            $i->addFinancementInstrument($f);
                            $this->em->persist($f);
                        }
                        if ($a === $annee && mt_rand(1, 10) > 1) {
                            $mode = self::MODES_ACCES[mt_rand(0, 3)];
                            $critique = mt_rand(1, 4) === 1;
                            $origine = mt_rand(1, 8) === 1 ? 'Fait maison' : 'Commercial';
                            $cper = mt_rand(1, 5) === 1;
                            $csv['equipements'][] = [$nom, $i->getNom(), $mode, $critique ? 'oui' : 'non', $origine, $cper ? 'oui' : 'non'];
                            if (!$sansComplements) {
                                $this->em->persist((new TdbEquipementComplement($i))->setModeAcces($mode)->setCritique($critique)->setOrigine($origine)->setCper($cper));
                            }
                        }
                    }
                }

                // Personnel : 1 à 7 personnes, parfois partagées entre plateformes
                $nb = mt_rand(1, 7);
                for ($k = 0; $k < $nb; $k++) {
                    if ($personnes && mt_rand(1, 6) === 1) {
                        $u = $personnes[array_rand($personnes)];
                    } else {
                        $nPersonne++;
                        $u = (new Utilisateur())
                            ->setPrenom(self::PRENOMS[array_rand(self::PRENOMS)])
                            ->setNom(self::NOMS[array_rand(self::NOMS)])
                            ->setEmail(sprintf('%s%03d@example.org', $prefixeEmail, $nPersonne))
                            ->setEmailValide(true)->setAdmis(false)->setRoles([])->setAttenteApprobationDU(false)
                            ->setCorps($corps[array_rand($corps)])
                            ->setTypeContrat($contrats[array_rand($contrats)])
                            ->setEmployeur($financeurs ? $financeurs[array_rand($financeurs)] : null)
                            ->setUnite($labo)->setDoctorant(mt_rand(1, 15) === 1);
                        if ($baps) {
                            $u->addBap($baps[array_rand($baps)]);
                        }
                        if ($emploisTypes) {
                            $u->addEmploiType($emploisTypes[array_rand($emploisTypes)]);
                        }
                        $this->em->persist($u);
                        $personnes[] = $u;
                        $genre = mt_rand(1, 100) <= 41 ? 'F' : 'H';
                        $naissance = $annee - mt_rand(24, 64);
                        $csv['personnels'][] = [$u->getEmail(), $genre, (string) $naissance];
                        if (!$sansComplements) {
                            $this->em->persist((new TdbPersonnelComplement($u))->setGenre($genre)->setAnneeNaissance($naissance));
                        }
                    }
                    foreach ($p->getPlateformeHistoriques() as $h) {
                        $php = (new PlateformeHistoriquePersonnel())->setUtilisateur($u)
                            ->setQuotite([20, 30, 50, 50, 80, 100, 100][mt_rand(0, 6)])
                            ->setResponsableTechnique($k === 0)->setResponsableScientifique(false)->setResponsablePlateforme($k === 0);
                        $h->addPlateformeHistoriquePersonnel($php);
                        $this->em->persist($php);
                    }
                }

                // Attributs de classement
                $reseau = self::RESEAUX[mt_rand(0, 2)];
                $type = array_rand(self::LABELLISATIONS);
                $label = self::LABELLISATIONS[$type][array_rand(self::LABELLISATIONS[$type])];
                $obs = mt_rand(1, 3) === 1 ? self::OBSERVATOIRES[array_rand(self::OBSERVATOIRES)] : null;
                $csv['plateformes'][] = [$nom, $reseau, $obs ? 'Observatoire OTELo' : '', $obs ?? '', $type, $label];
                if (!$sansComplements) {
                    $this->em->persist((new TdbPlateformeAttribut($p))->setReseau($reseau)->setObservatoireType($obs ? 'Observatoire OTELo' : null)
                        ->setObservatoire($obs)->setLabellisationType($type)->setLabellisation($label));
                }
            }
        }

        // Enquêtes utilisateurs (anonymes) : chaque répondant cite 1 à 4 plateformes
        $profils = ['C/EC' => 46, 'IR' => 11, 'Autres PARs' => 21, 'Doc/Post-Doc' => 22];
        $types = ['Expert', 'Fréquent', 'Régulier', 'Occasionnel'];
        for ($r = 1; $r <= ($distante ? 80 : 200); $r++) {
            $nReponse++;
            $labo = array_rand($equipes);
            $profil = $this->tirage($profils);
            $observatoire = mt_rand(1, 6) === 1 ? self::OBSERVATOIRES[array_rand(self::OBSERVATOIRES)] : null;
            $enquete = $observatoire ? 'observatoires' : 'utilisateurs';
            $commentaire = mt_rand(1, 12) === 1 ? 'Commentaire libre de démonstration n°' . $r : null;
            $nb = mt_rand(1, 4);
            for ($k = 0; $k < $nb; $k++) {
                [$p, $nom] = $plateformes[array_rand($plateformes)];
                $ligne = [$enquete, sprintf('R%04d', $nReponse), $labo, $labo . '-' . $equipes[$labo][array_rand($equipes[$labo])], $profil,
                    mt_rand(1, 3) === 1 ? 'Contractuel' : 'Permanent', $observatoire ?? '', $nom, $types[mt_rand(0, 3)], $k === 0 ? ($commentaire ?? '') : ''];
                $csv['enquetes'][] = $ligne;
                if (!$sansComplements) {
                    $this->em->persist((new TdbEnqueteReponse($ligne[0], $ligne[1]))->setLaboratoire($ligne[2])->setEquipe($ligne[3])->setProfil($ligne[4])
                        ->setStatut($ligne[5])->setObservatoire($ligne[6] ?: null)->setPlateforme($p)->setPlateformeLibelle($nom)
                        ->setTypeUtilisateur($ligne[8])->setCommentaire($ligne[9] ?: null));
                }
            }
        }

        if (!$sansComplements) {
            foreach ($csv as $type => $lignes) {
                $this->em->persist((new TdbImport($type))->setFichier('données de démonstration')->setLignesImportees(\count($lignes)));
            }
        }
        $this->em->flush();

        // Fichiers CSV équivalents, pour tester l'écran d'import
        $dossier = $this->kernel->getProjectDir() . '/var/tableau-de-bord-demo';
        @mkdir($dossier, 0775, true);
        $entetes = [
            'plateformes' => ['plateforme', 'reseau', 'observatoire_type', 'observatoire', 'labellisation_type', 'labellisation'],
            'equipements' => ['plateforme', 'nom_equipement', 'mode_acces', 'critique', 'origine', 'cper'],
            'personnels' => ['email', 'genre', 'annee_naissance'],
            'enquetes' => ['enquete', 'id_reponse', 'laboratoire', 'equipe', 'profil', 'statut', 'observatoire', 'plateforme', 'type_utilisateur', 'commentaire'],
        ];
        foreach ($csv as $type => $lignes) {
            $f = fopen("$dossier/$type.csv", 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, $entetes[$type], ';', '"', '');
            foreach ($lignes as $l) {
                fputcsv($f, $l, ';', '"', '');
            }
            fclose($f);
        }

        $io->success(sprintf('%d plateformes, %d personnes et %d réponses d\'enquête fictives créées%s. CSV d\'exemple : %s', \count($plateformes), \count($personnes), $nReponse,
            $tags ? ' (tags ' . implode(', ', $tags) . ' sur chaque plateforme)' : '', $dossier));

        return Command::SUCCESS;
    }

    /** @return int[] n entiers dont la somme vaut 100 */
    private function repartition(int $n): array
    {
        $poids = [];
        for ($i = 0; $i < $n; $i++) {
            $poids[] = mt_rand(1, 10) ** 2;
        }
        $total = array_sum($poids);
        $parts = array_map(fn($p) => (int) floor($p * 100 / $total), $poids);
        $parts[0] += 100 - array_sum($parts);

        return $parts;
    }

    private function tirage(array $poids): string
    {
        $x = mt_rand(1, array_sum($poids));
        foreach ($poids as $cle => $p) {
            $x -= $p;
            if ($x <= 0) {
                return $cle;
            }
        }

        return array_key_first($poids);
    }
}
