<?php

namespace App\Service;

use App\Entity\Harvester;
use App\Exception\DonneesMoissonneesInvalides;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Ajoute aux tableaux de bord les plateformes des instances Socle moissonnées (entité Harvester).
 *
 * Chaque instance distante est interrogée sur /api/hmt/tableau-de-bord avec ses identifiants machine.
 * La réponse est mise en cache une heure par instance et par année. Les droits de l'utilisateur
 * (ses tags, ou un rôle de direction) sont vérifiés à chaque requête, comme pour la liste des plateformes.
 *
 * Une instance injoignable ou qui renvoie des données invalides est signalée « indisponible » ;
 * une instance qui ne connaît pas encore ce point d'accès (HTTP 404) est signalée « ancienne ».
 * Dans les deux cas, les autres plateformes restent affichées.
 */
class TableauDeBordMoissonnageService
{
    public const STATUT_OK = 'ok';
    public const STATUT_INDISPONIBLE = 'indisponible';
    public const STATUT_ANCIENNE = 'ancienne';
    public const STATUT_EXCLUE = 'exclue';

    private const DUREE_CACHE = 3600;
    /** Une instance pas encore mise à jour est réinterrogée plus tôt. */
    private const DUREE_CACHE_ANCIENNE = 600;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly HarvesterService $harvesterService,
        private readonly LoggerInterface $logger,
        /** Essais locaux uniquement (TDB_MOISSONNAGE_HTTP=true) : interroge les instances en HTTP non chiffré. */
        private readonly bool $httpNonChiffre = false,
    ) {}

    /**
     * @return array{annees: list<int>, instances: list<array{host: string, statut: string, plateformes: int}>, plateformes: list<array>, equipements: list<array>, personnels: list<array>, enquetes: list<array>}
     */
    public function getDonnees(?int $annee, bool $interroger = true): array
    {
        $resultat = ['annees' => [], 'instances' => [], 'plateformes' => [], 'equipements' => [], 'personnels' => [], 'enquetes' => []];
        $annees = [];

        /** @var Harvester $harvester */
        foreach ($this->em->getRepository(Harvester::class)->findAll() as $harvester) {
            $host = (string) $harvester->getHost();
            if (!$interroger) {
                $resultat['instances'][] = ['host' => $host, 'statut' => self::STATUT_EXCLUE, 'plateformes' => 0];
                continue;
            }

            try {
                $reponse = $this->cache->get($this->cleCache($harvester, $annee), function (ItemInterface $item) use ($harvester, $annee): array {
                    $reponse = $this->interroger($harvester, $annee);
                    $item->expiresAfter($reponse === null ? self::DUREE_CACHE_ANCIENNE : self::DUREE_CACHE);

                    return ['ancienne' => $reponse === null, 'donnees' => $reponse];
                });
            } catch (DonneesMoissonneesInvalides | HttpClientExceptionInterface $e) {
                // Rien n'est mis en cache : l'instance sera réinterrogée à la prochaine requête
                $this->logger->warning(sprintf('Tableaux de bord : instance moissonnée %s indisponible : %s', $host, $e->getMessage()));
                $resultat['instances'][] = ['host' => $host, 'statut' => self::STATUT_INDISPONIBLE, 'plateformes' => 0];
                continue;
            }

            if ($reponse['ancienne']) {
                $resultat['instances'][] = ['host' => $host, 'statut' => self::STATUT_ANCIENNE, 'plateformes' => 0];
                continue;
            }

            $nombre = $this->ajouterDonneesAutorisees($resultat, $annees, $host, $reponse['donnees']);
            $resultat['instances'][] = ['host' => $host, 'statut' => self::STATUT_OK, 'plateformes' => $nombre];
        }

        krsort($annees);
        $resultat['annees'] = array_keys($annees);

        return $resultat;
    }

    private function cleCache(Harvester $harvester, ?int $annee): string
    {
        // Les identifiants font partie de la clé : un jeton remplacé invalide aussitôt le cache
        return 'tdb_moissonnage_v1_' . substr(hash('sha256', json_encode([
            $harvester->getHost(),
            $harvester->getClientId(),
            $harvester->getClientSecret(),
            $annee,
        ], JSON_THROW_ON_ERROR)), 0, 40);
    }

    /**
     * @return array|null null si l'instance ne connaît pas ce point d'accès (version antérieure de Socle)
     * @throws DonneesMoissonneesInvalides|HttpClientExceptionInterface
     */
    private function interroger(Harvester $harvester, ?int $annee): ?array
    {
        $host = (string) $harvester->getHost();
        $schema = $this->httpNonChiffre ? 'http' : 'https';
        $reponse = $this->httpClient->request('GET', "$schema://$host/api/hmt/tableau-de-bord", [
            'timeout' => 15,
            'query' => $annee === null ? [] : ['annee' => $annee],
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
            ],
        ]);
        $statut = $reponse->getStatusCode();
        if ($statut === 404) {
            return null;
        }
        if ($statut >= 400) {
            throw new DonneesMoissonneesInvalides(sprintf('réponse HTTP %d', $statut));
        }

        return $this->valider($reponse->toArray(false));
    }

    /**
     * Vérifie la structure et le type de chaque valeur : les données distantes ne sont jamais renvoyées telles quelles.
     *
     * @throws DonneesMoissonneesInvalides
     */
    private function valider(array $brut): array
    {
        if (($brut['version'] ?? null) !== TableauDeBordService::VERSION_MOISSONNAGE) {
            throw new DonneesMoissonneesInvalides('version de format inconnue');
        }
        foreach (['plateformesAnnees', 'plateformes', 'equipements', 'personnels', 'enquetes'] as $cle) {
            if (!isset($brut[$cle]) || !is_array($brut[$cle]) || !array_is_list($brut[$cle])) {
                throw new DonneesMoissonneesInvalides("liste « $cle » absente ou invalide");
            }
        }

        $donnees = ['plateformesAnnees' => [], 'plateformes' => [], 'equipements' => [], 'personnels' => [], 'enquetes' => []];
        foreach ($brut['plateformesAnnees'] as $p) {
            $donnees['plateformesAnnees'][] = [
                'id' => $this->identifiant($p['id'] ?? null),
                'tagsIds' => $this->listeEntiers($p['tagsIds'] ?? null),
                'annees' => $this->listeEntiers($p['annees'] ?? null),
            ];
        }
        foreach ($brut['plateformes'] as $p) {
            if (!is_array($p) || !is_string($p['nom'] ?? null)) {
                throw new DonneesMoissonneesInvalides('plateforme invalide');
            }
            $utilisation = is_array($p['utilisation'] ?? null) ? $p['utilisation'] : [];
            $donnees['plateformes'][] = [
                'id' => $this->identifiant($p['id'] ?? null),
                'tagsIds' => $this->listeEntiers($p['tagsIds'] ?? null),
                'nom' => $p['nom'],
                'nomLong' => $this->texte($p['nomLong'] ?? null),
                'annee' => $this->entier($p['annee'] ?? null),
                'brouillon' => ($p['brouillon'] ?? false) === true,
                'unite' => $this->texte($p['unite'] ?? null) ?? 'Non renseignée',
                'ville' => $this->texte($p['ville'] ?? null),
                'instrumentNational' => ($p['instrumentNational'] ?? false) === true,
                'remplissage' => $this->nombre($p['remplissage'] ?? null),
                'tags' => $this->listeTextes($p['tags'] ?? []),
                'reseaux' => $this->listeTextes($p['reseaux'] ?? []),
                'observatoires' => $this->classes($p['observatoires'] ?? []),
                'labellisations' => $this->classes($p['labellisations'] ?? []),
                'utilisation' => [
                    'equipeOperante' => $this->nombre($utilisation['equipeOperante'] ?? null),
                    'collaborationInterne' => $this->nombre($utilisation['collaborationInterne'] ?? null),
                    'collaborationExterne' => $this->nombre($utilisation['collaborationExterne'] ?? null),
                    'prestation' => $this->nombre($utilisation['prestation'] ?? null),
                ],
            ];
        }
        foreach ($brut['equipements'] as $e) {
            if (!is_array($e)) {
                throw new DonneesMoissonneesInvalides('équipement invalide');
            }
            $donnees['equipements'][] = [
                'id' => $this->identifiant($e['id'] ?? null),
                'plateformeId' => $this->identifiant($e['plateformeId'] ?? null),
                'nom' => $this->texte($e['nom'] ?? null),
                'marque' => $this->texte($e['marque'] ?? null),
                'modele' => $this->texte($e['modele'] ?? null),
                'annee' => $this->entier($e['annee'] ?? null),
                'nombre' => $this->entier($e['nombre'] ?? null) ?? 1,
                'cout' => $this->nombre($e['cout'] ?? null),
                'financeurs' => $this->listeTextes($e['financeurs'] ?? []),
                'modeAcces' => $this->texte($e['modeAcces'] ?? null),
                'critique' => $this->booleen($e['critique'] ?? null),
                'origine' => $this->texte($e['origine'] ?? null),
                'cper' => $this->booleen($e['cper'] ?? null),
            ];
        }
        foreach ($brut['personnels'] as $r) {
            if (!is_array($r)) {
                throw new DonneesMoissonneesInvalides('personnel invalide');
            }
            $donnees['personnels'][] = [
                'personne' => $this->identifiant($r['personne'] ?? null),
                'plateformeId' => $this->identifiant($r['plateformeId'] ?? null),
                'etp' => $this->nombre($r['etp'] ?? null),
                'statut' => $this->texte($r['statut'] ?? null),
                'corps' => $this->texte($r['corps'] ?? null),
                'bap' => $this->texte($r['bap'] ?? null),
                'emploiType' => $this->texte($r['emploiType'] ?? null),
                'employeur' => $this->texte($r['employeur'] ?? null),
                'unite' => $this->texte($r['unite'] ?? null),
                // Jamais repris d'une autre instance, même si elle les envoyait
                'genre' => null,
                'age' => null,
            ];
        }
        foreach ($brut['enquetes'] as $s) {
            if (!is_array($s) || !is_string($s['enquete'] ?? null) || !is_scalar($s['reponse'] ?? null)) {
                throw new DonneesMoissonneesInvalides('réponse d\'enquête invalide');
            }
            if (($s['plateformeId'] ?? null) === null) {
                continue;
            }
            $donnees['enquetes'][] = [
                'enquete' => $s['enquete'],
                'reponse' => (string) $s['reponse'],
                'laboratoire' => $this->texte($s['laboratoire'] ?? null),
                'equipe' => $this->texte($s['equipe'] ?? null),
                'profil' => $this->texte($s['profil'] ?? null),
                'statut' => $this->texte($s['statut'] ?? null),
                'observatoire' => $this->texte($s['observatoire'] ?? null),
                'plateformeId' => $this->identifiant($s['plateformeId']),
                'plateforme' => $this->texte($s['plateforme'] ?? null),
                'typeUtilisateur' => $this->texte($s['typeUtilisateur'] ?? null),
                'commentaire' => $this->texte($s['commentaire'] ?? null),
            ];
        }

        return $donnees;
    }

    /**
     * Garde les plateformes que l'utilisateur peut voir et préfixe les identifiants par l'instance,
     * pour qu'ils ne se confondent pas avec ceux des plateformes locales.
     */
    private function ajouterDonneesAutorisees(array &$resultat, array &$annees, string $host, array $donnees): int
    {
        $prefixe = static fn(int $id): string => $host . '#' . $id;

        foreach ($donnees['plateformesAnnees'] as $p) {
            if ($this->harvesterService->verifPermission($p['tagsIds'])) {
                foreach ($p['annees'] as $a) {
                    $annees[$a] = true;
                }
            }
        }

        $autorisees = [];
        foreach ($donnees['plateformes'] as $p) {
            if (isset($autorisees[$p['id']]) || !$this->harvesterService->verifPermission($p['tagsIds'])) {
                continue;
            }
            $autorisees[$p['id']] = true;
            unset($p['tagsIds']);
            $resultat['plateformes'][] = ['id' => $prefixe($p['id']), 'instance' => $host] + $p + ['uniteId' => null];
        }
        foreach ($donnees['equipements'] as $e) {
            if (isset($autorisees[$e['plateformeId']])) {
                $resultat['equipements'][] = ['id' => $prefixe($e['id']), 'plateformeId' => $prefixe($e['plateformeId'])] + $e;
            }
        }
        foreach ($donnees['personnels'] as $r) {
            if (isset($autorisees[$r['plateformeId']])) {
                $resultat['personnels'][] = ['personne' => $prefixe($r['personne']), 'plateformeId' => $prefixe($r['plateformeId'])] + $r;
            }
        }
        foreach ($donnees['enquetes'] as $s) {
            if (isset($autorisees[$s['plateformeId']])) {
                // la réponse est préfixée aussi : les décomptes de répondants distincts ne mélangent pas les instances
                $resultat['enquetes'][] = ['reponse' => $host . '#' . $s['reponse'], 'plateformeId' => $prefixe($s['plateformeId'])] + $s;
            }
        }

        return count($autorisees);
    }

    private function identifiant(mixed $v): int
    {
        if (!is_int($v) || $v <= 0) {
            throw new DonneesMoissonneesInvalides('identifiant invalide');
        }

        return $v;
    }

    private function entier(mixed $v): ?int
    {
        return is_int($v) ? $v : null;
    }

    private function nombre(mixed $v): int|float|null
    {
        return is_int($v) || is_float($v) ? $v : null;
    }

    private function booleen(mixed $v): ?bool
    {
        return is_bool($v) ? $v : null;
    }

    private function texte(mixed $v): ?string
    {
        return is_string($v) || is_int($v) || is_float($v) ? mb_substr((string) $v, 0, 2000) : null;
    }

    /** @return list<int> */
    private function listeEntiers(mixed $v): array
    {
        if (!is_array($v)) {
            throw new DonneesMoissonneesInvalides('liste d\'entiers invalide');
        }

        return array_values(array_filter($v, 'is_int'));
    }

    /** @return list<string> */
    private function listeTextes(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter(array_map(fn($t) => $this->texte($t), $v), static fn(?string $t) => $t !== null)) : [];
    }

    /** @return list<array{type: string, nom: string}> */
    private function classes(mixed $v): array
    {
        if (!is_array($v)) {
            return [];
        }
        $classes = [];
        foreach ($v as $c) {
            $type = is_array($c) ? $this->texte($c['type'] ?? null) : null;
            $nom = is_array($c) ? $this->texte($c['nom'] ?? null) : null;
            if ($type !== null || $nom !== null) {
                $classes[] = ['type' => $type ?? 'Non précisé', 'nom' => $nom ?? $type];
            }
        }

        return $classes;
    }
}
