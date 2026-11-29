<?php

namespace App\Entity\TableauDeBord;

use App\Entity\Plateforme;
use Doctrine\ORM\Mapping as ORM;

/**
 * Attributs de classement d'une plateforme non gérés par Socle (réseau, observatoire, labellisation),
 * importés depuis un fichier complémentaire pour les tableaux de bord. Une plateforme peut avoir plusieurs lignes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tdb_plateforme_attribut')]
class TdbPlateformeAttribut
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Plateforme::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Plateforme $plateforme;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reseau = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $observatoireType = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $observatoire = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $labellisationType = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $labellisation = null;

    public function __construct(Plateforme $plateforme)
    {
        $this->plateforme = $plateforme;
    }

    public function getId(): ?int { return $this->id; }
    public function getPlateforme(): Plateforme { return $this->plateforme; }
    public function getReseau(): ?string { return $this->reseau; }
    public function setReseau(?string $v): static { $this->reseau = $v; return $this; }
    public function getObservatoireType(): ?string { return $this->observatoireType; }
    public function setObservatoireType(?string $v): static { $this->observatoireType = $v; return $this; }
    public function getObservatoire(): ?string { return $this->observatoire; }
    public function setObservatoire(?string $v): static { $this->observatoire = $v; return $this; }
    public function getLabellisationType(): ?string { return $this->labellisationType; }
    public function setLabellisationType(?string $v): static { $this->labellisationType = $v; return $this; }
    public function getLabellisation(): ?string { return $this->labellisation; }
    public function setLabellisation(?string $v): static { $this->labellisation = $v; return $this; }
}
