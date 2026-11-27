<?php

namespace App\Entity\TableauDeBord;

use App\Entity\Instrument;
use Doctrine\ORM\Mapping as ORM;

/** Caractéristiques d'équipement non saisies dans Socle (mode d'accès, criticité, origine, CPER). */
#[ORM\Entity]
#[ORM\Table(name: 'tdb_equipement_complement')]
class TdbEquipementComplement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Instrument::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Instrument $instrument;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $modeAcces = null;

    #[ORM\Column(nullable: true)]
    private ?bool $critique = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $origine = null;

    #[ORM\Column(nullable: true)]
    private ?bool $cper = null;

    public function __construct(Instrument $instrument)
    {
        $this->instrument = $instrument;
    }

    public function getId(): ?int { return $this->id; }
    public function getInstrument(): Instrument { return $this->instrument; }
    public function getModeAcces(): ?string { return $this->modeAcces; }
    public function setModeAcces(?string $v): static { $this->modeAcces = $v; return $this; }
    public function isCritique(): ?bool { return $this->critique; }
    public function setCritique(?bool $v): static { $this->critique = $v; return $this; }
    public function getOrigine(): ?string { return $this->origine; }
    public function setOrigine(?string $v): static { $this->origine = $v; return $this; }
    public function isCper(): ?bool { return $this->cper; }
    public function setCper(?bool $v): static { $this->cper = $v; return $this; }
}
