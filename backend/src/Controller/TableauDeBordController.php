<?php

namespace App\Controller;

use App\Service\TableauDeBordImportService;
use App\Service\TableauDeBordService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class TableauDeBordController extends AbstractController
{
    public function __construct(
        private readonly TableauDeBordService $tdb,
        private readonly TableauDeBordImportService $import,
    ) {}

    /** Jeu de données des tableaux de bord, limité aux plateformes lisibles par l'utilisateur. */
    #[Route('/tableau-de-bord/donnees', methods: ['GET'])]
    public function donnees(Request $request): JsonResponse
    {
        $annee = $this->annee($request);

        // moissonnees=0 : sans les plateformes des autres instances (n'attend pas les instances lentes)
        return $this->json($this->tdb->getDonnees($annee, $request->query->getBoolean('moissonnees', true)));
    }

    /**
     * Données des tableaux de bord pour une instance Socle qui moissonne celle-ci.
     * Authentification par identifiants machine (en-tête Basic), comme les autres points d'accès /hmt.
     */
    #[Route('/hmt/tableau-de-bord', methods: ['GET'])]
    public function donneesPourMachine(Request $request): JsonResponse
    {
        $authorisation = (string) $request->headers->get('Authorization', '');
        $identifiants = str_starts_with($authorisation, 'Basic ') ? base64_decode(substr($authorisation, 6), true) : false;
        if ($identifiants === false || !str_contains($identifiants, ':')) {
            throw new BadRequestHttpException('En-tête Authorization (Basic) absent ou invalide.');
        }
        [$clientId, $clientSecret] = explode(':', $identifiants, 2);

        return $this->json($this->tdb->getDonneesPourMachine($clientId, $clientSecret, $this->annee($request)));
    }

    #[Route('/admin/tableau-de-bord/imports', methods: ['GET'])]
    public function imports(): JsonResponse
    {
        $this->import->verifierAdmin();

        return $this->json([
            'types' => TableauDeBordImportService::COLONNES,
            'imports' => $this->tdb->getImports(),
        ]);
    }

    #[Route('/admin/tableau-de-bord/import/{type}', methods: ['POST'], requirements: ['type' => '[a-z]+'])]
    public function importer(string $type, Request $request): JsonResponse
    {
        return $this->json($this->import->importer($type, $request->files->get('fichier'), $request->query->getBoolean('simulation')));
    }

    #[Route('/admin/tableau-de-bord/import/{type}', methods: ['DELETE'], requirements: ['type' => '[a-z]+'])]
    public function vider(string $type): JsonResponse
    {
        $this->import->vider($type);

        return $this->json(['message' => 'Données supprimées.']);
    }

    #[Route('/admin/tableau-de-bord/modele/{type}', methods: ['GET'], requirements: ['type' => '[a-z]+'])]
    public function modele(string $type): Response
    {
        return new Response($this->import->getModele($type), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele_' . $type . '.csv"',
        ]);
    }

    private function annee(Request $request): ?int
    {
        if (!$request->query->has('annee') || $request->query->get('annee') === '') {
            return null;
        }
        $annee = filter_var($request->query->get('annee'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 2200]]);
        if ($annee === false) {
            throw new BadRequestHttpException('Année invalide.');
        }

        return $annee;
    }
}
