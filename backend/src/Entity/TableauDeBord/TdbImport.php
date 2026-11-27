<?php

namespace App\Entity\TableauDeBord;

use Doctrine\ORM\Mapping as ORM;

/** Journal des imports de données complémentaires (un enregistrement par type, remplacé à chaque import). */
#[ORM\Entity]
#[ORM\Table(name: 'tdb_import')]
class TdbImport
{
    #[ORM\Id]
    #[ORM\Column(length: 50)]
    private string $type;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fichier = null;

    #[ORM\Column]
    private int $lignesImportees = 0;

    #[ORM\Column]
    private int $lignesIgnorees = 0;

    #[ORM\Column(type: 'json')]
    private array $erreurs = [];

    public function __construct(string $type)
    {
        $this->type = $type;
        $this->date = new \DateTimeImmutable();
    }

    public function getType(): string { return $this->type; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function setDate(\DateTimeImmutable $v): static { $this->date = $v; return $this; }
    public function getFichier(): ?string { return $this->fichier; }
    public function setFichier(?string $v): static { $this->fichier = $v; return $this; }
    public function getLignesImportees(): int { return $this->lignesImportees; }
    public function setLignesImportees(int $v): static { $this->lignesImportees = $v; return $this; }
    public function getLignesIgnorees(): int { return $this->lignesIgnorees; }
    public function setLignesIgnorees(int $v): static { $this->lignesIgnorees = $v; return $this; }
    public function getErreurs(): array { return $this->erreurs; }
    public function setErreurs(array $v): static { $this->erreurs = $v; return $this; }
}
