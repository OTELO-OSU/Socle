<?php

namespace App\Controller;

use App\DTO\PlateformeHistoriqueDTO;
use App\Service\PlateformeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class PlateformeController extends AbstractController
{
    public function __construct(
        private readonly PlateformeService $plateformeService,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug
    ) {}

    #[Route('/plateforme', methods: ['GET'])]
    public function getPlateforme(Request $request): Response
    {
        $page = max(1, (int)$request->query->get('page', 1));
        $search = $request->query->get('search', null);
        $tags = $request->query->get('tags', null);
        if ($tags !== null) {
            $tags = explode(',', $tags);
            $tags = array_map('intval', $tags);
        }
        $tri = $request->query->get('tri', 'habituel');
        $debut = $this->debug ? hrtime(true) : null;
        $plateformes = $this->plateformeService->getPlateformeParPage($page, $search, $tags, $tri);
        $debutSerialisation = $this->debug ? hrtime(true) : null;
        $response = $this->json($plateformes, 200, [], ['groups' => ['plateforme:list']]);
        if ($this->debug) {
            $fin = hrtime(true);
            error_log('[Timer plateforme controleur] ' . json_encode([
                'service_ms' => round(($debutSerialisation - $debut) / 1e6, 2),
                'serialisation_ms' => round(($fin - $debutSerialisation) / 1e6, 2),
            ], JSON_THROW_ON_ERROR));
        }
        return $response;
    }

    #[Route('/plateforme/publique', methods: ['GET'])]
    public function getPlateformePublique(Request $request): Response
    {
        $plateformes = $this->plateformeService->getPlateformePublique($request->query->getBoolean('local'));
        return $this->json($plateformes, 200, [], ['groups' => ['plateforme:list:publique']]);
    }

    #[Route('/plateforme/inscription', methods: ['GET'])]
    public function getPlateformesInscription(): Response
    {
        return $this->json(['plateformes' => $this->plateformeService->getPlateformesInscription()]);
    }

    #[Route('/plateforme/{id}', methods: ['DELETE'], requirements: ['id' => '\\d+'])]
    public function supprPlateforme(int $id): Response
    {
        $this->plateformeService->supprimerPlateforme($id);

        return $this->json(
            ['message' => $this->translator->trans('plateforme.succes.plateforme_supprimee')],
            200,
        );
    }

    #[Route('/plateforme/{id}', methods: ['GET'], requirements: ['id' => '\\d+'])]
    public function getPlateformeDetail(int $id): Response
    {
        $plateforme = $this->plateformeService->getPlateformeAvecDernierHistorique($id);

        return $this->json(
            $plateforme,
            200,
            [],
            [
                'groups' => ['plateforme:detail', 'instrument:mutualisation']
            ]
        );
    }

    #[Route('/plateforme', methods: ['POST'])]
    public function creerPlateforme(Request $request): Response
    {
        $json = json_decode($request->getContent(), true);
        if (!isset($json['nom'])) {
            throw new BadRequestHttpException($this->translator->trans('plateforme.exception.plateforme_nom_manquant'));
        }

        $plt = $this->plateformeService->creerPlateforme($json['nom']);
        return $this->json(['message' => $this->translator->trans('plateforme.succes.plateforme_cree'), 'plateforme_id' => $plt->getId()], 201);
    }

    #[Route('/plateforme', methods: ['PUT'])]
    public function sauvegarderPlateforme(Request $request): Response
    {
        $json = json_decode($request->getContent(), true);
        $brouillon = $json['brouillon'] ?? null;
        if ($brouillon === null) {
            throw new BadRequestHttpException($this->translator->trans('plateforme.exception.plateforme_status_manquant'));
        }
        unset($json['brouillon']);

        $dto = $this->serializer->deserialize(json_encode($json), PlateformeHistoriqueDTO::class, 'json');

        $errors = [];

        if ($brouillon) {
            // Plateforme enregistrée en tant que brouillon, on ne fait rien de plus
            $errors = $this->validator->validate($dto, null, ['Default', 'brouillon']);
        } else {
            // Plateforme enregistrée pour validation. Vérification du groupe validation
            $errors = $this->validator->validate($dto, null, ['Default', 'validation']);

            if (count($errors) === 0) {
                $errors = $this->validator->validate($dto, null, ['post_validation']);
            }
        }

        $errorMessages = [];

        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['messageArray' => $errorMessages], 400);
        }

        $instrumentsCrees = $this->plateformeService->sauvegarderPlateforme($dto, $brouillon);
        return $this->json([
            'message' => $this->translator->trans('plateforme.succes.plateforme_sauvegardee'),
            'instruments_crees' => $instrumentsCrees,
        ], 200);
    }

    #[Route('/plateforme/test', methods: ['POST'])]
    public function testPlateforme(Request $request): Response
    {
        if (!$this->getUser()) {
            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('auth.exception.non_connecte'));
        }

        $json = json_decode($request->getContent(), true);

        $dto = $this->serializer->deserialize(json_encode($json), PlateformeHistoriqueDTO::class, 'json');

        $errors = [];

        // Plateforme enregistrée pour validation. Vérification du groupe validation
        $errors = $this->validator->validate($dto, null, ['Default', 'validation']);

        if (count($errors) === 0) {
            $errors = $this->validator->validate($dto, null, ['post_validation']);
        }

        $errorMessages = [];

        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['messageArray' => $errorMessages], 400);
        }

        return $this->json(['message' => $this->translator->trans('plateforme.succes.plateforme_prete_validation')], 200);
    }
}
