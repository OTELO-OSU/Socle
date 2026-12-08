<?php

namespace App\Service;

use App\Entity\Entite;
use App\Entity\Harvester;
use App\Entity\Plateforme;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurMachine;
use App\Security\Voter\UtilisateurVoter;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class HarvesterService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HttpClientInterface $httpClient,
        private readonly Security $security,
        private readonly PlateformeService $plateformeService,
        private readonly TranslatorInterface $translator,
        private readonly CacheInterface $cache,
    ) {}

    public function creerHMT(string $clientId): array
    {
        if (!$this->security->isGranted(UtilisateurVoter::GERER_HMT, Utilisateur::class)) throw new AccessDeniedHttpException($this->translator->trans('harvester.exception.gerer_harvester'));
        $this->em->getRepository(UtilisateurMachine::class)->findOneBy(["clientId" => $clientId]) && throw new ConflictHttpException($this->translator->trans('harvester.exception.utilisateur_machine_existe'));

        $clientSecret = bin2hex(random_bytes(16));
        $hashedClientSecret = hash('sha256', $clientSecret);

        $user = new Utilisateur();
        $user->setAdmis(\false);
        $user->setEmailValide(\false);
        $user->setAttenteApprobationDU(\false);
        $user->setDoctorant(\false);
        $user->setRoles(["ROLE_MACHINE"]);

        $userMachine = new UtilisateurMachine();
        $userMachine->setClientId($clientId);
        $userMachine->setClientSecret($hashedClientSecret);
        $userMachine->setUtilisateur($user);
        $this->em->persist($user);
        $this->em->persist($userMachine);
        $this->em->flush();

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        $hmt = \base64_encode($clientId) . "." . \base64_encode($clientSecret) . "." . \base64_encode($host);

        return ["hmt" => $hmt];
    }

    public function ajoutHMT(string $hmt): void
    {
        if (!$this->security->isGranted(UtilisateurVoter::GERER_HMT, Utilisateur::class)) throw new AccessDeniedHttpException($this->translator->trans('harvester.exception.gerer_harvester'));

        $parts = explode(".", $hmt);
        if (count($parts) !== 3) {
            throw new BadRequestHttpException($this->translator->trans('harvester.exception.hmt_invalide'));
        }
        $clientId = base64_decode($parts[0]);
        $clientSecret = base64_decode($parts[1]);
        $host = base64_decode($parts[2]);

        $this->em->getRepository(Harvester::class)->findOneBy(["host" => $host]) && throw new ConflictHttpException($this->translator->trans('harvester.exception.harvester_existe'));

        $harvester = new Harvester();
        $harvester->setClientId($clientId);
        $harvester->setClientSecret($clientSecret);
        $harvester->setHost($host);
        $this->em->persist($harvester);
        $this->em->flush();
    }

    public function getPlateformeListePourMachine(string $clientId, string $clientSecret, bool $inclureAyantAcces = true): array
    {
        $hashedClientSecret = hash('sha256', $clientSecret);
        $harvester = $this->em->getRepository(UtilisateurMachine::class)->findOneBy(["clientId" => $clientId, "clientSecret" => $hashedClientSecret]) ?? throw new NotFoundHttpException($this->translator->trans('utilisateur.exception.utilisateur_machine_nf'));
        $tagsUserMachine = $harvester->getUtilisateur()->getUtilisateurTags();
        $arrayIds = [];
        foreach ($tagsUserMachine as $tag) {
            $arrayIds[] = $tag->getTagId();
        }
        $plateformesTags = $this->plateformeService->getPlateformeAuxTags($arrayIds);
        $plateformes = [];
        foreach ($plateformesTags as $plateformeTag) {
            $plateforme =  $plateformeTag->getPlateforme();
            $plateforme->setPourcentageRemplissage($this->plateformeService->getPlateformePourcentage($plateforme->getLastHistorique()));
            $plateforme->setReadonly(true);
            if ($inclureAyantAcces) {
                $plateforme->setAyantAcces($this->em->getRepository(Utilisateur::class)->findUserAyantAccesPlateforme($plateforme));
            }
            $plateformes[] = $plateforme;
        }

        return $plateformes;
    }

    public function getPlateformePubliquePourMachine(string $clientId, string $clientSecret): array
    {
        return array_values(array_filter(
            $this->getPlateformeListePourMachine($clientId, $clientSecret, false),
            static fn(Plateforme $plateforme): bool => $plateforme->getLastHistorique()?->isBrouillon() === false
        ));
    }

    public function getToutesLesPlateformesPourMachine(
        string $clientId,
        string $clientSecret,
        ?int $tagId = null,
        ?int $laboId = null
    ): array {
        $machine = $this->getUtilisateurMachine($clientId, $clientSecret);

        if ($tagId !== null && $laboId !== null) {
            throw new BadRequestHttpException($this->translator->trans('harvester.exception.un_seul_filtre_export'));
        }

        // Même périmètre que /hmt/plateformes : uniquement les plateformes qui portent un tag du compte machine.
        // L'instance qui partage choisit ainsi ce qu'elle expose (tags du HMT dans Admin › Harvester).
        $tagsMachine = $this->getTagsMachine($machine);
        $plateformes = [];
        foreach ($tagsMachine === [] ? [] : $this->plateformeService->getPlateformeAuxTags($tagsMachine) as $association) {
            $plateforme = $association->getPlateforme();
            $plateformes[$plateforme->getId()] = $plateforme;
        }

        return array_values(array_filter(
            array_values($plateformes),
            static function (Plateforme $platform) use ($tagId, $laboId): bool {
                $lastHistorique = $platform->getLastHistorique();
                if ($lastHistorique === null) {
                    return false;
                }

                if ($tagId !== null && !$platform->getPlateformeTags()->exists(
                    static fn(int $key, \App\Entity\PlateformeTags $tag): bool => $tag->getTagId() === $tagId
                )) {
                    return false;
                }

                return $laboId === null || $lastHistorique->getLaboratoireOperateur()?->getId() === $laboId;
            }
        ));
    }

    public function getPlateformeDetailPourMachine(string $clientId, string $clientSecret, int $plateformeId): Plateforme
    {
        $harvester = $this->getUtilisateurMachine($clientId, $clientSecret);
        $plateformeMere = $this->plateformeService->getPlateformeAvecDernierHistorique($plateformeId, true);

        $tagsUserMachine = $harvester->getUtilisateur()->getUtilisateurTags();
        $arrayIds = [];
        foreach ($tagsUserMachine as $tag) {
            $arrayIds[] = $tag->getTagId();
        }

        $plateformeTags = $plateformeMere->getPlateformeTags();
        $arrayTags = [];
        foreach ($plateformeTags as $PlateformeTags) {
            $arrayTags[] = $PlateformeTags->getTagId();
        }

        if (empty(array_intersect($arrayIds, $arrayTags))) {
            throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.acces_plateforme'));
        } else {
            return $plateformeMere;
        }
    }

    public function getPlateformeDetailPourMachineSansPermission(string $clientId, string $clientSecret, int $plateformeId): Plateforme
    {
        // Nom historique conservé : le périmètre est désormais celui des tags du compte machine
        return $this->getPlateformeDetailPourMachine($clientId, $clientSecret, $plateformeId);
    }

    public function getUtilisateurMachine(string $clientId, string $clientSecret): UtilisateurMachine
    {
        $hashedClientSecret = hash('sha256', $clientSecret);

        return $this->em->getRepository(UtilisateurMachine::class)->findOneBy([
            'clientId' => $clientId,
            'clientSecret' => $hashedClientSecret,
        ]) ?? throw new NotFoundHttpException($this->translator->trans('utilisateur.exception.utilisateur_machine_nf'));
    }

    public function getUnitesPourMachine(string $clientId, string $clientSecret): array
    {
        $this->getUtilisateurMachine($clientId, $clientSecret);

        return array_map(
            static fn(Entite $unite): array => [
                'id' => $unite->getId(),
                'nom' => $unite->getNom(),
                'acronyme' => $unite->getAcronyme(),
                'codeUnite' => $unite->getCodeUnite(),
            ],
            $this->em->getRepository(Entite::class)->findBy(['laboratoire' => true])
        );
    }

    public function getUnitesDistantesPourExport(): array
    {
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $unites = [];
        $instancesIndisponibles = [];
        $instancesAnciennes = [];
        foreach ($this->em->getRepository(Harvester::class)->findAll() as $harvester) {
            $host = $harvester->getHost();
            $cacheKey = 'unites_export_v3_' . substr(hash('sha256', json_encode([
                $host,
                $harvester->getClientId(),
                $harvester->getClientSecret()
            ], JSON_THROW_ON_ERROR)), 0, 36);
            try {
                $unitesInstance = $this->cache->get($cacheKey, function (ItemInterface $item) use ($harvester, $host): array {
                    try {
                        $response = $this->httpClient->request('GET', "https://$host/api/hmt/unites/export", [
                            'timeout' => 10,
                            'headers' => [
                                'Accept' => 'application/json',
                                'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
                            ],
                        ]);
                        $status = $response->getStatusCode();
                        $ancienne = $status === 404;
                        if ($status >= 400) {
                            throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_refused'), $host));
                        } else {
                            $unites = $response->toArray(false);
                        }
                    } catch (TransportExceptionInterface | DecodingExceptionInterface $e) {
                        throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_indisponible_fetch'), $host), $e);
                    }

                    if (!array_is_list($unites)) {
                        throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
                    }
                    foreach ($unites as $unite) {
                        if (!is_array($unite) || !is_int($unite['id'] ?? null) || $unite['id'] <= 0 || !is_string($unite['nom'] ?? null)) {
                            throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
                        }
                        foreach (['acronyme', 'codeUnite'] as $champ) {
                            if (isset($unite[$champ]) && !is_string($unite[$champ])) {
                                throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
                            }
                        }
                    }
                    $item->expiresAfter(3600);
                    return ['unites' => $unites, 'ancienne' => $ancienne];
                });
            } catch (ServiceUnavailableHttpException) {
                $instancesIndisponibles[] = $host;
                continue;
            }

            if ($unitesInstance['ancienne']) {
                $instancesAnciennes[] = $host;
            }
            foreach ($unitesInstance['unites'] as $unite) {
                $unites[] = [
                    'host' => $host,
                    'id' => $unite['id'],
                    'nom' => $unite['nom'],
                    'acronyme' => $unite['acronyme'] ?? null,
                    'codeUnite' => $unite['codeUnite'] ?? null,
                ];
            }
        }

        return ['unites' => $unites, 'instances_indisponibles' => $instancesIndisponibles, 'instances_anciennes' => $instancesAnciennes];
    }

    public function getListePlateformeHarveste(bool $failOnUnavailable = false): array
    {
        // verifier que le user est connecté
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $harvesters = $this->em->getRepository(Harvester::class)->findAll();

        $plateformesArray = [];

        foreach ($harvesters as $harvester) {
            $host = $harvester->getHost();
            try {
                // Création du header Authorization en Basic Auth avec le clientId et le clientSecret
                $authorizationHeader = 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret());
                $response = $this->httpClient->request('GET', "https://$host/api/hmt/plateformes", [
                    'timeout' => 10,
                    'headers' => [
                        'Accept' => 'application/json',
                        'Authorization' => $authorizationHeader,
                    ],
                ]);
            } catch (TransportExceptionInterface $e) {
                if ($failOnUnavailable) {
                    throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_indisponible'), $host), $e);
                }
                continue;
            }

            if ($response->getStatusCode() >= 400) {
                if ($failOnUnavailable) {
                    throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_refused'), $host));
                }
                continue;
            }

            $plateformes = $response->toArray(false);

            if (!is_array($plateformes)) {
                if ($failOnUnavailable) {
                    throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
                }
                continue;
            }

            foreach ($plateformes as $plateforme) {
                $tagsPlateforme = $plateforme['tags_ids'] ?? [];
                $bool = $this->verifPermission($tagsPlateforme);
                if ($bool) {
                    $plateformesArray[$host][] = $plateforme;
                }
            }
        }

        return $plateformesArray;
    }

    /**
     * @return array{plateformes: array, instances_indisponibles: list<string>}
     */
    public function getPlateformesMoissonnees(): array
    {
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $resultat = [];
        $instancesIndisponibles = [];
        foreach ($this->em->getRepository(Harvester::class)->findAll() as $harvester) {
            $host = $harvester->getHost();
            $cacheKey = 'plateformes_moissonnees_v2_' . substr(hash('sha256', json_encode([
                $host,
                $harvester->getClientId(),
                $harvester->getClientSecret()
            ], JSON_THROW_ON_ERROR)), 0, 36);

            try {
                $plateformes = $this->cache->get($cacheKey, function (ItemInterface $item) use ($harvester, $host): array {
                    try {
                        $response = $this->httpClient->request('GET', "https://$host/api/hmt/plateformes", [
                            'timeout' => 10,
                            'headers' => [
                                'Accept' => 'application/json',
                                'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
                            ],
                        ]);
                        $status = $response->getStatusCode();
                        if ($status >= 400) {
                            throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_erreur_http'), $host, $status));
                        }
                        $plateformes = $response->toArray(false);
                    } catch (TransportExceptionInterface | DecodingExceptionInterface $e) {
                        throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_indisponible_fetch'), $host), $e);
                    }

                    if (!array_is_list($plateformes)) {
                        throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
                    }
                    foreach ($plateformes as $plateforme) {
                        if (
                            !is_array($plateforme) || !isset($plateforme['id'], $plateforme['dernier_historique']['nom_officiel'], $plateforme['tags_ids'])
                            || !is_array($plateforme['tags_ids'])
                        ) {
                            throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_platform'), $host));
                        }
                    }
                    $item->expiresAfter(3600);
                    return $plateformes;
                });
            } catch (ServiceUnavailableHttpException) {
                $instancesIndisponibles[] = $host;
                continue;
            }

            $ids = [];
            foreach ($plateformes as $plateforme) {
                if ($this->verifPermission($plateforme['tags_ids']) && !isset($ids[$plateforme['id']])) {
                    $ids[$plateforme['id']] = true;
                    $plateforme['instance_host'] = $host;
                    $resultat[] = $plateforme;
                }
            }
        }
        return ['plateformes' => $resultat, 'instances_indisponibles' => $instancesIndisponibles];
    }

    public function getPlateformesHarvesterPourAdmin(): array
    {
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $resultat = [];
        $instancesIndisponibles = [];
        foreach ($this->em->getRepository(Harvester::class)->findAll() as $harvester) {
            $host = $harvester->getHost();
            $cacheKey = 'plateformes_moissonnees_v2_' . substr(hash('sha256', json_encode([
                $host,
                $harvester->getClientId(),
                $harvester->getClientSecret()
            ], JSON_THROW_ON_ERROR)), 0, 36);

            try {
                $plateformes = $this->cache->get($cacheKey, function (ItemInterface $item) use ($harvester, $host): array {
                    try {
                        $response = $this->httpClient->request('GET', "https://$host/api/hmt/plateformes", [
                            'timeout' => 10,
                            'headers' => [
                                'Accept' => 'application/json',
                                'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
                            ],
                        ]);
                        $status = $response->getStatusCode();
                        if ($status >= 400) {
                            throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_erreur_http'), $host, $status));
                        }
                        $plateformes = $response->toArray(false);
                    } catch (TransportExceptionInterface | DecodingExceptionInterface $e) {
                        throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_indisponible_fetch'), $host), $e);
                    }

                    if (!array_is_list($plateformes)) {
                        throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
                    }
                    foreach ($plateformes as $plateforme) {
                        if (
                            !is_array($plateforme) || !isset($plateforme['id'], $plateforme['dernier_historique']['nom_officiel'], $plateforme['tags_ids'])
                            || !is_array($plateforme['tags_ids'])
                        ) {
                            throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_platform'), $host));
                        }
                    }
                    $item->expiresAfter(3600);
                    return $plateformes;
                });
            } catch (ServiceUnavailableHttpException) {
                $instancesIndisponibles[] = $host;
                continue;
            }

            $ids = [];
            foreach ($plateformes as $plateforme) {
                if (!isset($ids[$plateforme['id']])) {
                    $ids[$plateforme['id']] = true;
                    $plateforme['instance_host'] = $host;
                    $resultat[] = $plateforme;
                }
            }
        }
        return ['plateformes' => $resultat, 'instances_indisponibles' => $instancesIndisponibles];
    }

    public function getToutesLesPlateformesHarvestePourExport(?int $tagId = null, ?int $laboId = null, ?string $hostFiltre = null): array
    {
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $platformsByHost = [];
        foreach ($this->em->getRepository(Harvester::class)->findAll() as $harvester) {
            $host = $harvester->getHost();
            if ($hostFiltre !== null && $host !== $hostFiltre) {
                continue;
            }

            try {
                $response = $this->httpClient->request('GET', "https://$host/api/hmt/plateformes/export", [
                    'timeout' => 10,
                    'query' => array_filter([
                        'tagId' => $tagId,
                        'laboId' => $laboId,
                    ], static fn(mixed $value): bool => $value !== null),
                    'headers' => [
                        'Accept' => 'application/json',
                        'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
                    ],
                ]);
            } catch (TransportExceptionInterface $e) {
                throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_indisponible'), $host), $e);
            }

            if ($response->getStatusCode() >= 400) {
                throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_refused'), $host));
            }

            $platforms = $response->toArray(false);
            if (!is_array($platforms) || !array_is_list($platforms)) {
                throw new ServiceUnavailableHttpException(null, sprintf($this->translator->trans('harvester.exception.harvester_invalide_list'), $host));
            }

            $platformsByHost[$host] = $platforms;
        }

        return $platformsByHost;
    }

    public function getDetailPlateformeHarvester(int $id, string $hosts): array
    {
        // verifier que le user est connecté
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $harvester = $this->em->getRepository(Harvester::class)->findOneBy(['host' => $hosts]);

        if (!$harvester) {
            throw new NotFoundHttpException($this->translator->trans('harvester.exception.harvester_nf'));
        }

        try {
            $authorizationHeader = 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret());
            $response = $this->httpClient->request('GET', "https://{$harvester->getHost()}/api/hmt/plateforme?plateformeId=$id", [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'Authorization' => $authorizationHeader,
                ],
            ]);
        } catch (Exception $e) {
            throw new ServiceUnavailableHttpException(null, $this->translator->trans('harvester.exception.harvester_donnees_indisponibles'));
        }

        $plateforme = $response->toArray(false);

        if (!is_array($plateforme)) {
            throw new ServiceUnavailableHttpException(null, $this->translator->trans('harvester.exception.harvester_donnees_indisponibles'));
        }

        $tagsPlateforme = $plateforme['tags_ids'] ?? [];
        $bool = $this->verifPermission($tagsPlateforme);
        if (!$bool) {
            throw new AccessDeniedHttpException($this->translator->trans('plateforme.exception.acces_plateforme'));
        }

        return $plateforme;
    }

    function supprimerHMT(int $id): void
    {
        if (!$this->security->isGranted(UtilisateurVoter::GERER_HMT, Utilisateur::class)) throw new AccessDeniedHttpException($this->translator->trans('harvester.exception.gerer_harvester'));

        $harvester = $this->em->getRepository(UtilisateurMachine::class)->find($id) ?? throw new NotFoundHttpException($this->translator->trans('utilisateur.exception.utilisateur_machine_nf'));
        $userMachine = $harvester->getUtilisateur();
        $this->em->remove($harvester);
        $this->em->remove($userMachine);
        $this->em->flush();
    }

    function supprimerHarvester(int $id): void
    {
        if (!$this->security->isGranted(UtilisateurVoter::GERER_HMT, Utilisateur::class)) throw new AccessDeniedHttpException($this->translator->trans('harvester.exception.gerer_harvester'));

        $harvester = $this->em->getRepository(Harvester::class)->find($id) ?? throw new NotFoundHttpException($this->translator->trans('harvester.exception.harvester_nf'));
        $this->em->remove($harvester);
        $this->em->flush();
    }

    function getHarvesters(): array
    {
        if (!$this->security->isGranted(UtilisateurVoter::GERER_HMT, Utilisateur::class)) throw new AccessDeniedHttpException($this->translator->trans('harvester.exception.gerer_harvester'));
        return $this->em->getRepository(Harvester::class)->findAll();
    }

    function getHMT(): array
    {
        if (!$this->security->isGranted(UtilisateurVoter::GERER_HMT, Utilisateur::class)) throw new AccessDeniedHttpException($this->translator->trans('harvester.exception.gerer_harvester'));
        return $this->em->getRepository(UtilisateurMachine::class)->findAll();
    }

    function verifPermission(array $tagsArray)
    {
        /** @var Utilisateur $user */
        $user = $this->security->getUser();
        if (\in_array('ROLE_ADMIN', $user->getRoles())) return true;
        if (\in_array('ROLE_DIR_OSU', $user->getRoles())) return true;
        if (\in_array('ROLE_DIR_OSU_DELEGUE', $user->getRoles())) return true;

        $userTags = $user->getUtilisateurTags()->map(fn($ut) => $ut->getTagId())->toArray();
        foreach ($tagsArray as $tagId) {
            if (\in_array($tagId, $userTags)) {
                return true;
            }
        }
        return false;
    }

    function getPlateformeHarvesteExportData(int $plateformeId, string $hosts): array
    {
        $this->getDetailPlateformeHarvester($plateformeId, $hosts);
        return $this->requestPlateformeHarvesteExportData($plateformeId, $hosts, '/api/hmt/plateforme/export-data');
    }

    function getPlateformeHarvesteExportDataSansPermission(int $plateformeId, string $hosts): array
    {
        if (!$this->security->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        return $this->requestPlateformeHarvesteExportData($plateformeId, $hosts, '/api/hmt/plateforme/export-data-all');
    }

    private function requestPlateformeHarvesteExportData(int $plateformeId, string $hosts, string $path): array
    {
        $harvester = $this->em->getRepository(Harvester::class)->findOneBy(['host' => $hosts]);

        if (!$harvester) {
            throw new NotFoundHttpException($this->translator->trans('harvester.exception.harvester_nf'));
        }

        try {
            $response = $this->httpClient->request('GET', "https://{$harvester->getHost()}{$path}?plateformeId=$plateformeId", [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'Authorization' => 'Basic ' . base64_encode($harvester->getClientId() . ':' . $harvester->getClientSecret()),
                ],
            ]);
        } catch (TransportExceptionInterface $e) {
            throw new ServiceUnavailableHttpException(null, $this->translator->trans('harvester.exception.harvester_donnees_indisponibles'), $e);
        }

        if ($response->getStatusCode() >= 400) {
            throw new ServiceUnavailableHttpException(null, $this->translator->trans('harvester.exception.harvester_donnees_indisponibles'));
        }

        $exportData = $response->toArray(false);
        if (
            !isset($exportData['platform'], $exportData['references'])
            || !is_array($exportData['platform'])
            || !is_array($exportData['platform']['dernier_historique'] ?? null)
            || !is_array($exportData['references'])
        ) {
            throw new ServiceUnavailableHttpException(null, $this->translator->trans('harvester.exception.harvester_donnees_invalides'));
        }

        // Apply pseudo_id override for remote platform
        $exportData['platform'] = $this->applyPseudoIdOverrideToRemotePlatformExport($exportData['platform'], $hosts);

        return $exportData;
    }

    private function applyPseudoIdOverrideToRemotePlatformExport(array $plateforme, string $instanceHost): array
    {
        if (isset($plateforme['id'])) {
            $mappedPseudoId = $this->plateformeService->getMappedPseudoIdForRemotePlatform((int)$plateforme['id'], $instanceHost);
            if ($mappedPseudoId) {
                $plateforme['pseudoId'] = $mappedPseudoId;
            }
        }
        return $plateforme;
    }

    /** @return list<int> tags du compte machine (périmètre des données partagées avec l'instance qui moissonne) */
    private function getTagsMachine(UtilisateurMachine $machine): array
    {
        $tags = [];
        foreach ($machine->getUtilisateur()?->getUtilisateurTags() ?? [] as $tag) {
            $tags[] = $tag->getTagId();
        }

        return $tags;
    }
}
