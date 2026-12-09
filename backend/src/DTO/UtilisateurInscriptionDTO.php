<?php

namespace App\DTO;

use App\Validator\EntityExists;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Groupes :
 * inscription: nom, prenom, email et token sont obligatoires
 * affiliation: parmis unite_demande_id, plateforme_demande_id et directeur_osu_demande, un dois être renseigné.
 * oauth: token est obligatoire
 */

class UtilisateurInscriptionDTO
{
    #[NotBlank(groups: ['inscription'], message: 'Le nom est obligatoire')]
    public ?string $nom = null;

    #[NotBlank(groups: ['inscription'], message: 'Le prénom est obligatoire')]
    public ?string $prenom = null;

    #[NotBlank(groups: ['inscription'], message: 'L\'email est obligatoire')]
    #[Assert\Email(groups: ['inscription'], message: 'L\'email doit être valide')]
    public ?string $email = null;

    #[NotBlank(groups: ['inscription'], message: 'L\'unité est obligatoire')]
    public ?int $unite_id = null;

    #[NotBlank(groups: ['basic'], message: 'Le mot de passe est obligatoire')]
    #[Assert\Length(min: 8, groups: ['basic'], minMessage: 'Le mot de passe doit contenir au moins 8 caractères.')]
    #[Assert\Regex(pattern: '/[^\p{L}\p{N}\p{M}\s]/u', groups: ['basic'], message: 'Le mot de passe doit contenir au moins un symbole.')]
    #[NotCompromisedPassword(groups: ['basic'], message: 'Le mot de passe n\'est pas assez complexe. Veuillez en choisir un autre.')]
    public ?string $mdp = null;

    public ?bool $directeur_unite_demande = null;

    #[EntityExists(entity: 'App\Entity\Plateforme', groups: ['affiliation'])]
    public ?int $plateforme_demande_id = null;

    #[NotBlank(groups: ['oauth'], message: 'Le token est obligatoire')]
    public ?string $token = null;

    #[Assert\Callback(groups: ['affiliation'])]
    public function validate(ExecutionContextInterface $context): void
    {
        $demande = 0;
        if ($this->plateforme_demande_id !== null) $demande++;
        if ($this->directeur_unite_demande === true) $demande++;

        if ($demande === 0) {
            $context->buildViolation('Au moins une demande doit être faite (plateforme, unité)')
                ->addViolation();
        } elseif ($demande > 1) {
            $context->buildViolation('Une seule demande doit être faite (plateforme, unité)')
                ->addViolation();
        }
    }
}
