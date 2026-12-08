<?php

namespace App\Controller;

use App\Repository\UtilisateurRepository;
use App\Service\MailerService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ContactController extends AbstractController
{
    #[Route('/contact', methods: ['POST'])]
    public function contact(
        Request $request,
        ValidatorInterface $validator,
        TranslatorInterface $translator,
        UtilisateurRepository $utilisateurRepository,
        MailerService $mailerService,
        #[Target('contact')]
        RateLimiterFactoryInterface $contactLimiter
    ): JsonResponse {
        $limiter = $contactLimiter->create($request->getClientIp());
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, $translator->trans('contact.exception.trop_de_messages'));
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['message' => $translator->trans('contact.exception.requete_invalide')], 400);
        }

        $nom = trim((string) ($data['nom'] ?? ''));
        $prenom = trim((string) ($data['prenom'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));

        $violations = $validator->validate(
            ['nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'message' => $message],
            new Assert\Collection([
                'nom' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
                'prenom' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
                'email' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)],
                'message' => [new Assert\NotBlank(), new Assert\Length(max: 5000)],
            ])
        );
        if (count($violations) > 0) {
            return $this->json(['message' => $translator->trans('contact.exception.champs_invalides')], 400);
        }

        $corps = "Nouveau message de contact\n\nNom : $nom\nPrénom : $prenom\nEmail : $email\n\n$message";
        // Retire les retours à la ligne pour éviter toute injection d'en-tête dans le sujet
        $sujet = 'Contact : ' . preg_replace('/\s+/', ' ', "$prenom $nom");

        $destinataires = array_values(array_filter(array_map(
            fn($admin) => $admin->getEmail(),
            $utilisateurRepository->findByRole('ROLE_ADMIN')
        )));

        if ($destinataires !== []) {
            $mailerService->sendEmailToUser($destinataires, $sujet, $corps, null, "Message envoyé depuis le formulaire de contact.");
        }

        return $this->json(['message' => $translator->trans('contact.succes.message_envoye')]);
    }
}
