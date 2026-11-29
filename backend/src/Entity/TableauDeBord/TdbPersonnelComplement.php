<?php

namespace App\Entity\TableauDeBord;

use App\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

/**
 * Données RH complémentaires (genre, année de naissance) importées pour les tableaux de bord.
 * Données personnelles : elles ne sont restituées que sous forme agrégée et aux seuls profils de direction.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tdb_personnel_complement')]
class TdbPersonnelComplement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(length: 1, nullable: true)]
    private ?string $genre = null;

    #[ORM\Column(nullable: true)]
    private ?int $anneeNaissance = null;

    public function __construct(Utilisateur $utilisateur)
    {
        $this->utilisateur = $utilisateur;
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getGenre(): ?string { return $this->genre; }
    public function setGenre(?string $v): static { $this->genre = $v; return $this; }
    public function getAnneeNaissance(): ?int { return $this->anneeNaissance; }
    public function setAnneeNaissance(?int $v): static { $this->anneeNaissance = $v; return $this; }
}
