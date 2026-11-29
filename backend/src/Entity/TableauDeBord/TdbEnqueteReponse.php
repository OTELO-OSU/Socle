<?php

namespace App\Entity\TableauDeBord;

use App\Entity\Plateforme;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne d'enquête utilisateurs : une réponse x une plateforme utilisée.
 * Le répondant est anonyme (identifiant de réponse uniquement).
 */
#[ORM\Entity]
#[ORM\Table(name: 'tdb_enquete_reponse')]
#[ORM\Index(columns: ['enquete'])]
class TdbEnqueteReponse
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $enquete;

    #[ORM\Column(length: 100)]
    private string $idReponse;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $laboratoire = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $equipe = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $profil = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $statut = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $observatoire = null;

    #[ORM\ManyToOne(targetEntity: Plateforme::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Plateforme $plateforme = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $plateformeLibelle = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $typeUtilisateur = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $commentaire = null;

    public function __construct(string $enquete, string $idReponse)
    {
        $this->enquete = $enquete;
        $this->idReponse = $idReponse;
    }

    public function getId(): ?int { return $this->id; }
    public function getEnquete(): string { return $this->enquete; }
    public function getIdReponse(): string { return $this->idReponse; }
    public function getLaboratoire(): ?string { return $this->laboratoire; }
    public function setLaboratoire(?string $v): static { $this->laboratoire = $v; return $this; }
    public function getEquipe(): ?string { return $this->equipe; }
    public function setEquipe(?string $v): static { $this->equipe = $v; return $this; }
    public function getProfil(): ?string { return $this->profil; }
    public function setProfil(?string $v): static { $this->profil = $v; return $this; }
    public function getStatut(): ?string { return $this->statut; }
    public function setStatut(?string $v): static { $this->statut = $v; return $this; }
    public function getObservatoire(): ?string { return $this->observatoire; }
    public function setObservatoire(?string $v): static { $this->observatoire = $v; return $this; }
    public function getPlateforme(): ?Plateforme { return $this->plateforme; }
    public function setPlateforme(?Plateforme $v): static { $this->plateforme = $v; return $this; }
    public function getPlateformeLibelle(): ?string { return $this->plateformeLibelle; }
    public function setPlateformeLibelle(?string $v): static { $this->plateformeLibelle = $v; return $this; }
    public function getTypeUtilisateur(): ?string { return $this->typeUtilisateur; }
    public function setTypeUtilisateur(?string $v): static { $this->typeUtilisateur = $v; return $this; }
    public function getCommentaire(): ?string { return $this->commentaire; }
    public function setCommentaire(?string $v): static { $this->commentaire = $v; return $this; }
}
