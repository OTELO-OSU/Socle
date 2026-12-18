<?php

namespace App\Controller;

use App\Entity\Instrument;
use App\Service\DictionnaireService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DictionnaireController extends AbstractController
{
    public function __construct(private readonly DictionnaireService $ds) {}

    #[Route('/dictionnaire/unites', methods: ['GET'])]
    public function getUnites(): Response
    {
        $unites = $this->ds->getUnite();

        return $this->json($unites, 200, [], ['groups' => 'unite:list']);
    }

    #[Route('/dictionnaire/employeurs', methods: ['GET'])]
    public function getEmployeurs(): Response
    {
        $employeurs = $this->ds->getEmployeur();

        return $this->json($employeurs, 200, [], ['groups' => 'employeur:list']);
    }

    #[Route('/dictionnaire/accessibilites_instrument', methods: ['GET'])]
    public function getAccessibilitesInstrument(): Response
    {
        return $this->json($this->optionsInstrument(Instrument::ACCESSIBILITES));
    }

    #[Route('/dictionnaire/operateurs_instrument', methods: ['GET'])]
    public function getOperateursInstrument(): Response
    {
        return $this->json($this->optionsInstrument(Instrument::OPERATEURS));
    }

    private function optionsInstrument(array $valeurs): array
    {
        $options = [];
        foreach ($valeurs as $code => $libelle) {
            $options[] = ['value' => $code, 'label' => $libelle];
        }

        return $options;
    }

    #[Route('/dictionnaire/treeview_financement', methods: ['GET'])]
    public function getTreeViewFinancement(): Response
    {
        $sources = $this->ds->getTreeViewFinancement();

        return $this->json($sources, 200, []);
    }

    #[Route('/dictionnaire/sources_financement', methods: ['GET'])]
    public function getSourcesFinancement(): Response
    {
        $sources = $this->ds->getSourceFinancement();

        return $this->json($sources, 200, [], ['groups' => 'source_financement:list']);
    }

    #[Route('/dictionnaire/corps', methods: ['GET'])]
    public function getCorps(): Response
    {
        $corps = $this->ds->getCorps();

        return $this->json($corps, 200, [], ['groups' => 'corps:list']);
    }

    #[Route('/dictionnaire/type_contrat', methods: ['GET'])]
    public function getTypeContrats(): Response
    {
        $typeContrats = $this->ds->getTypeContrat();

        return $this->json($typeContrats, 200, [], ['groups' => 'type_contrat:list']);
    }

    #[Route('/dictionnaire/type_contrat_maintenance', methods: ['GET'])]
    public function getTypeContratsMaintenance(): Response
    {
        $typeContrats = $this->ds->getTypeContratsMaintenance();

        return $this->json($typeContrats, 200, [], ['groups' => 'type_contrat_maintenance:list']);
    }

    #[Route('/dictionnaire/villes', methods: ['GET'])]
    public function getVilles(): Response
    {
        $villes = $this->ds->getVille();
        return $this->json($villes, 200, [], ['groups' => 'ville:list']);
    }

    #[Route('/dictionnaire/baps', methods: ['GET'])]
    public function getBaps(): Response
    {
        $baps = $this->ds->getBaps();
        return $this->json($baps, 200, [], ['groups' => 'bap:list']);
    }

    #[Route('/dictionnaire/cnus', methods: ['GET'])]
    public function getCnus(): Response
    {
        $cnus = $this->ds->getCnu();
        return $this->json($cnus, 200, [], ['groups' => 'cnu:list']);
    }

    #[Route('/dictionnaire/sections_cnrs', methods: ['GET'])]
    public function getSectionsCNRS(): Response
    {
        $sections = $this->ds->getSectionsCNRS();
        return $this->json($sections, 200, [], ['groups' => 'section_cnrs:list']);
    }

    #[Route('/dictionnaire/operations', methods: ['GET'])]
    public function getOperations(): Response
    {
        $operations = $this->ds->getOperations();
        return $this->json($operations, 200, [], ['groups' => 'operation:list']);
    }

    #[Route('/dictionnaire/universites', methods: ['GET'])]
    public function getUniversites(): Response
    {
        $universites = $this->ds->getUniversites();
        return $this->json($universites, 200, [], ['groups' => 'universite:list']);
    }

    #[Route('/dictionnaire/determination_tarif', methods: ['GET'])]
    public function getDeterminationTarif(): Response
    {
        $determinationTarif = $this->ds->getDeterminationTarif();
        return $this->json($determinationTarif, 200, [], ['groups' => 'determination_tarif:list']);
    }

    #[Route('/dictionnaire/modalites_recrutement', methods: ['GET'])]
    public function getModalitesRecrutement(): Response
    {
        $modalites = $this->ds->getModaliteRecrutement();
        return $this->json($modalites, 200, [], ['groups' => 'modalite_recrutement:list']);
    }
}
