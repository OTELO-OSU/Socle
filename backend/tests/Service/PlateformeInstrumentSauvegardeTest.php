<?php

namespace App\Tests\Service;

use App\DTO\PlateformeHistoriqueDTO;
use App\Entity\Entite;
use App\Entity\Instrument;
use App\Entity\Parametre;
use App\Entity\Plateforme;
use App\Entity\PlateformeHistorique;
use App\Service\PlateformeService;
use App\Validator\EntityExistsValidator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

class PlateformeInstrumentSauvegardeTest extends TestCase
{
    public function testValidationOperateurFacultatif(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                EntityExistsValidator::class => new EntityExistsValidator($this->createStub(EntityManagerInterface::class)),
            ]))
            ->getValidator();
        $base = ['futur' => false, 'nom' => 'A', 'nombre' => 1, 'source_financement' => []];
        $dto = new PlateformeHistoriqueDTO();
        $dto->instruments = [
            $base,
            $base + ['operateur' => null],
            $base + ['operateur' => 'tous'],
            $base + ['operateur' => 'collaborateur_academique'],
            $base + ['operateur' => 'interne_osu'],
            $base + ['operateur' => 'interne_umr'],
            $base + ['operateur' => 'Autre'],
            $base + ['operateur' => ''],
            $base + ['operateur' => ['tous']],
        ];

        foreach (['brouillon', 'validation'] as $groupe) {
            $paths = [];
            foreach ($validator->validate($dto, null, ['Default', $groupe]) as $error) {
                if (str_ends_with($error->getPropertyPath(), '[operateur]')) {
                    $paths[] = $error->getPropertyPath();
                }
            }
            self::assertSame(['instruments[6][operateur]', 'instruments[7][operateur]', 'instruments[8][operateur]'], $paths);
        }
    }

    public function testOperateurEnregistreEffaceEtDupliquePourLesDeuxTemporalites(): void
    {
        $service = (new \ReflectionClass(PlateformeService::class))->newInstanceWithoutConstructor();
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))]);

        foreach ([false, true] as $futur) {
            $instrument = new Instrument();
            $payload = [
                'nom' => 'Test', 'marque' => null, 'modele' => null, 'nombre' => 1,
                'cout' => null, 'valeur_remplacement' => null, 'duree_utilisation' => null,
                'operation_id' => null, 'operateur' => 'interne_osu',
            ];
            $method = new \ReflectionMethod(PlateformeService::class, $futur ? 'appliquerChampsInstrumentFutur' : 'appliquerChampsInstrumentActuel');
            $method->invoke($service, $instrument, $payload);
            self::assertSame('interne_osu', $instrument->getOperateur());
            $data = $serializer->normalize($instrument, null, ['groups' => ['plateforme:detail']]);
            self::assertSame('interne_osu', $data['operateur']);
            $copie = (new \ReflectionMethod(PlateformeService::class, 'dupliquerInstrument'))
                ->invoke($service, $instrument, new PlateformeHistorique());
            self::assertSame('interne_osu', $copie->getOperateur());
            self::assertSame('Interne OSU', (new PlateformeHistorique())->getDictionnaire()['operateurs_instrument'][$copie->getOperateur()]);

            unset($payload['operateur']);
            $method->invoke($service, $instrument, $payload);
            self::assertSame('interne_osu', $instrument->getOperateur());
            $payload['operateur'] = null;
            $method->invoke($service, $instrument, $payload);
            self::assertNull($instrument->getOperateur());
        }
    }

    public function testValidationAccessibiliteFacultative(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                EntityExistsValidator::class => new EntityExistsValidator($this->createStub(EntityManagerInterface::class)),
            ]))
            ->getValidator();
        $base = ['futur' => false, 'nom' => 'A', 'nombre' => 1, 'source_financement' => []];
        $dto = new PlateformeHistoriqueDTO();
        $dto->instruments = [
            $base,
            $base + ['accessibilite' => null],
            $base + ['accessibilite' => 'libre_service'],
            $base + ['accessibilite' => 'utilisateur_encadre'],
            $base + ['accessibilite' => 'utilisateur_export'],
            $base + ['accessibilite' => 'personnel_dedie'],
            $base + ['accessibilite' => 'Autre'],
            $base + ['accessibilite' => ''],
            $base + ['accessibilite' => ['Libre service']],
        ];

        foreach (['brouillon', 'validation'] as $groupe) {
            $paths = [];
            foreach ($validator->validate($dto, null, ['Default', $groupe]) as $error) {
                if (str_ends_with($error->getPropertyPath(), '[accessibilite]')) {
                    $paths[] = $error->getPropertyPath();
                }
            }
            self::assertSame(['instruments[6][accessibilite]', 'instruments[7][accessibilite]', 'instruments[8][accessibilite]'], $paths);
        }
    }

    public function testAccessibiliteEnregistreeEffaceeEtDupliqueePourLesDeuxTemporalites(): void
    {
        $service = (new \ReflectionClass(PlateformeService::class))->newInstanceWithoutConstructor();
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))]);

        foreach ([false, true] as $futur) {
            $instrument = new Instrument();
            $payload = [
                'nom' => 'Test', 'marque' => null, 'modele' => null, 'nombre' => 1,
                'cout' => null, 'valeur_remplacement' => null, 'duree_utilisation' => null,
                'operation_id' => null, 'accessibilite' => 'utilisateur_encadre',
            ];
            $method = new \ReflectionMethod(PlateformeService::class, $futur ? 'appliquerChampsInstrumentFutur' : 'appliquerChampsInstrumentActuel');
            $method->invoke($service, $instrument, $payload);
            self::assertSame('utilisateur_encadre', $instrument->getAccessibilite());
            $data = $serializer->normalize($instrument, null, ['groups' => ['plateforme:detail']]);
            self::assertSame('utilisateur_encadre', $data['accessibilite']);
            $copie = (new \ReflectionMethod(PlateformeService::class, 'dupliquerInstrument'))
                ->invoke($service, $instrument, new PlateformeHistorique());
            self::assertSame('utilisateur_encadre', $copie->getAccessibilite());
            self::assertSame('Utilisateur encadrée', (new PlateformeHistorique())->getDictionnaire()['accessibilites_instrument'][$copie->getAccessibilite()]);

            unset($payload['accessibilite']);
            $method->invoke($service, $instrument, $payload);
            self::assertSame('utilisateur_encadre', $instrument->getAccessibilite());
            $payload['accessibilite'] = null;
            $method->invoke($service, $instrument, $payload);
            self::assertNull($instrument->getAccessibilite());
        }
    }

    public function testValidationAcheteurFacultatifEtEmployeur(): void
    {
        $employeur = (new Entite())->setEmployeur(true);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(
            static fn(array $criteria) => $criteria === ['id' => 1, 'employeur' => true] ? $employeur : null
        );
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                EntityExistsValidator::class => new EntityExistsValidator($em),
            ]))
            ->getValidator();
        $dto = new PlateformeHistoriqueDTO();
        $base = ['futur' => false, 'nom' => 'A', 'nombre' => 1, 'source_financement' => []];
        $dto->instruments = [
            $base,
            $base + ['acheteur_id' => null],
            $base + ['acheteur_id' => 1],
            $base + ['acheteur_id' => 2],
            $base + ['acheteur_id' => 999],
            $base + ['acheteur_id' => '1'],
        ];

        foreach (['brouillon', 'validation'] as $groupe) {
            $paths = [];
            foreach ($validator->validate($dto, null, ['Default', $groupe]) as $error) {
                if (str_ends_with($error->getPropertyPath(), '[acheteur_id]')) {
                    $paths[] = $error->getPropertyPath();
                }
            }
            self::assertSame(['instruments[3][acheteur_id]', 'instruments[4][acheteur_id]', 'instruments[5][acheteur_id]'], $paths);
        }
    }

    public function testAcheteurEnregistreEffaceEtDupliquePourLesDeuxTemporalites(): void
    {
        $acheteur = (new Entite())->setEmployeur(true)->setNom('Employeur');
        (new \ReflectionProperty(Entite::class, 'id'))->setValue($acheteur, 7);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getReference')->willReturn($acheteur);
        $service = (new \ReflectionClass(PlateformeService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PlateformeService::class, 'em'))->setValue($service, $em);

        foreach ([false, true] as $futur) {
            $instrument = new Instrument();
            $payload = [
                'nom' => 'Test', 'marque' => null, 'modele' => null, 'nombre' => 1,
                'cout' => null, 'valeur_remplacement' => null, 'duree_utilisation' => null,
                'operation_id' => null, 'acheteur_id' => 7,
            ];
            $method = new \ReflectionMethod(PlateformeService::class, $futur ? 'appliquerChampsInstrumentFutur' : 'appliquerChampsInstrumentActuel');
            $method->invoke($service, $instrument, $payload);
            self::assertSame(7, $instrument->getAcheteurId());

            $copie = (new \ReflectionMethod(PlateformeService::class, 'dupliquerInstrument'))
                ->invoke($service, $instrument, new PlateformeHistorique());
            self::assertSame($acheteur, $copie->getAcheteur());
            $historique = new PlateformeHistorique();
            $historique->addInstrument($copie);
            self::assertSame('Employeur', $historique->getDictionnaire()['employeurs'][7]['nom']);

            unset($payload['acheteur_id']);
            $method->invoke($service, $instrument, $payload);
            self::assertSame($acheteur, $instrument->getAcheteur());
            $payload['acheteur_id'] = null;
            $method->invoke($service, $instrument, $payload);
            self::assertNull($instrument->getAcheteurId());
        }
    }

    public function testSerialisationDeAcheteur(): void
    {
        $acheteur = (new Entite())->setEmployeur(true);
        (new \ReflectionProperty(Entite::class, 'id'))->setValue($acheteur, 7);
        $instrument = (new Instrument())->setAcheteur($acheteur);
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))]);

        $data = $serializer->normalize($instrument, null, ['groups' => ['plateforme:detail'], 'skip_null_values' => false]);
        self::assertSame(7, $data['acheteur_id']);
        self::assertArrayNotHasKey('acheteur', $data);
        $instrument->setAcheteur(null);
        $data = $serializer->normalize($instrument, null, ['groups' => ['plateforme:detail'], 'skip_null_values' => false]);
        self::assertNull($data['acheteur_id']);
    }

    public function testValidationDuNomSelonLaTemporalite(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                EntityExistsValidator::class => new EntityExistsValidator($this->createStub(EntityManagerInterface::class)),
            ]))
            ->getValidator();
        $dto = new PlateformeHistoriqueDTO();
        $dto->instruments = [
            ['futur' => false, 'nom' => null, 'nombre' => 1, 'source_financement' => []],
            ['futur' => true, 'nom' => '', 'nombre' => 1, 'source_financement' => []],
            ['futur' => true, 'nom' => '0', 'nombre' => 1, 'source_financement' => []],
            ['futur' => null, 'nom' => null, 'nombre' => 1, 'source_financement' => []],
            ['futur' => true, 'nombre' => 1, 'source_financement' => []],
        ];

        foreach (['brouillon', 'validation'] as $groupe) {
            $errors = $validator->validate($dto, null, ['Default', $groupe]);
            $noms = [];
            foreach ($errors as $error) {
                if (preg_match('/^instruments\[\d+\]\[nom\]$/', $error->getPropertyPath())) {
                    $noms[$error->getPropertyPath()] = (string) $error->getMessage();
                }
            }

            self::assertSame([
                'instruments[0][nom]' => "Equipements > Actuels: Le nom de l'équipement est requis.",
                'instruments[1][nom]' => "Equipements > Futurs: Le nom de l'équipement est requis.",
                'instruments[3][nom]' => "Le nom de l'équipement est requis.",
                'instruments[4][nom]' => 'This field is missing.',
            ], $noms);
        }
    }

    public function testValidationDuFinancementSelonLaTemporalite(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                EntityExistsValidator::class => new EntityExistsValidator($this->createStub(EntityManagerInterface::class)),
            ]))
            ->getValidator();
        $dto = new PlateformeHistoriqueDTO();
        $dto->instruments = [
            ['futur' => false, 'nom' => 'A', 'nombre' => 1, 'source_financement' => []],
            ['futur' => true, 'nom' => 'B', 'nombre' => 1, 'source_financement' => []],
            ['futur' => false, 'nom' => 'C', 'nombre' => 1, 'source_financement' => [['financeur_id' => null, 'taux' => null]]],
            ['futur' => true, 'nom' => 'D', 'nombre' => 1, 'source_financement' => [['financeur_id' => null, 'taux' => null]]],
            ['futur' => true, 'nom' => 'E', 'nombre' => 1, 'source_financement' => [['financeur_id' => 1, 'taux' => 50], ['financeur_id' => 1, 'taux' => 50]]],
            ['futur' => false, 'nom' => 'F', 'nombre' => 1, 'source_financement' => [['financeur_id' => 2, 'taux' => 50], ['financeur_id' => 2, 'taux' => 50]]],
        ];

        foreach (['brouillon', 'validation'] as $groupe) {
            $messages = [];
            foreach ($validator->validate($dto, null, ['Default', $groupe]) as $error) {
                $messages[] = (string) $error->getMessage();
            }

            foreach (['Actuels' => 'C', 'Futurs' => 'D'] as $temporalite => $nomInstrument) {
                $prefixe = "Equipements > $temporalite: ";
                self::assertContains($prefixe . "Le financeur de l'équipement $nomInstrument est requis.", $messages);
                self::assertContains($prefixe . "Le taux de financement de l'équipement $nomInstrument est requis.", $messages);
                $nomSourceFinancement = $temporalite === 'Actuels' ? 'A' : 'B';
                if ($groupe === 'validation') {
                    self::assertContains($prefixe . "La source de financement de l'équipement $nomSourceFinancement est requise.", $messages);
                } else {
                    self::assertNotContains($prefixe . "La source de financement de l'équipement $nomSourceFinancement est requise.", $messages);
                }
                self::assertContains($prefixe . "Un même financeur ne peut apparaître qu'une seule fois pour un instrument.", $messages);
            }
        }

        $dto->instruments = [
            ['futur' => false, 'nom' => 'A', 'source_financement' => [['financeur_id' => 1, 'taux' => 50]]],
            ['futur' => true, 'nom' => 'B', 'source_financement' => [['financeur_id' => 2, 'taux' => 75]]],
        ];
        $messages = [];
        foreach ($validator->validate($dto, null, ['post_validation']) as $error) {
            if (str_starts_with($error->getPropertyPath(), 'instruments[')) {
                $messages[] = (string) $error->getMessage();
            }
        }
        self::assertSame([
            "Equipements > Actuels: La somme des taux de source de financement de l'équipement A doit être égale à 100%.",
            "Equipements > Futurs: La somme des taux de source de financement de l'équipement B doit être égale à 100%.",
        ], $messages);
    }

    public function testMessageTauxFinancementAvecEtSansNomInstrument(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                EntityExistsValidator::class => new EntityExistsValidator($this->createStub(EntityManagerInterface::class)),
            ]))
            ->getValidator();
        $dto = new PlateformeHistoriqueDTO();
        $dto->instruments = [
            ['futur' => false, 'nom' => 'Test A', 'nombre' => 1, 'source_financement' => [['financeur_id' => 1, 'taux' => null]]],
            ['futur' => true, 'nom' => 'Instrument Test', 'nombre' => 1, 'source_financement' => [['financeur_id' => 1, 'taux' => null]]],
            ['futur' => true, 'nombre' => 1, 'source_financement' => [['financeur_id' => 1, 'taux' => null]]],
        ];

        foreach (['brouillon', 'validation'] as $groupe) {
            $messages = [];
            foreach ($validator->validate($dto, null, ['Default', $groupe]) as $error) {
                if (preg_match('/^instruments\[\d+\]\[source_financement\]\[0\]\[taux\]$/', $error->getPropertyPath())) {
                    $messages[$error->getPropertyPath()] = (string) $error->getMessage();
                }
            }

            self::assertSame([
                'instruments[0][source_financement][0][taux]' => "Equipements > Actuels: Le taux de financement de l'équipement Test A est requis.",
                'instruments[1][source_financement][0][taux]' => "Equipements > Futurs: Le taux de financement de l'équipement Instrument Test est requis.",
                'instruments[2][source_financement][0][taux]' => "Equipements > Futurs: Le taux de financement de l'équipement est requis.",
            ], $messages);
        }
    }

    public function testLesIdentifiantsCreesSontReutilisesAuDeuxiemeEnregistrement(): void
    {
        $plateforme = new Plateforme();
        $historique = (new PlateformeHistorique())->setAnnee(2025);
        $plateforme->addPlateformeHistorique($historique);
        $annee = (new Parametre())->setValeur('2025');

        $plateformeRepository = $this->createStub(EntityRepository::class);
        $plateformeRepository->method('find')->willReturn($plateforme);
        $parametreRepository = $this->createStub(EntityRepository::class);
        $parametreRepository->method('findOneBy')->willReturn($annee);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn(string $class) => match ($class) {
                Plateforme::class => $plateformeRepository,
                Parametre::class => $parametreRepository,
            }
        );
        $em->method('flush')->willReturnCallback(static function () use ($historique): void {
            $id = 1;
            foreach ($historique->getInstruments() as $instrument) {
                if ($instrument->getId() === null) {
                    (new \ReflectionProperty(Instrument::class, 'id'))->setValue($instrument, $id);
                }
                ++$id;
            }
        });

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn(string $attribute) => $attribute === 'SAUVEGARDER');
        $service = (new \ReflectionClass(PlateformeService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PlateformeService::class, 'em'))->setValue($service, $em);
        (new \ReflectionProperty(PlateformeService::class, 'security'))->setValue($service, $security);

        $dto = new PlateformeHistoriqueDTO();
        $dto->id = 1;
        $dto->nom_officiel = 'Test';
        $dto->personnels = [];
        $dto->instruments = [
            [
                'id' => 'actuel-temporaire', 'futur' => false, 'nom' => 'Actuel', 'nombre' => 1,
                'marque' => null, 'modele' => null, 'cout' => null, 'valeur_remplacement' => null,
                'duree_utilisation' => null, 'source_financement' => [],
            ],
            [
                'id' => 'futur-temporaire', 'futur' => true, 'nom' => 'Futur', 'nombre' => 1,
                'marque' => null, 'modele' => null, 'cout' => null, 'operation_id' => null,
                'source_financement' => [],
            ],
        ];

        $ids = $service->sauvegarderPlateforme($dto, true);
        self::assertSame([
            ['id_client' => 'actuel-temporaire', 'id' => 1],
            ['id_client' => 'futur-temporaire', 'id' => 2],
        ], $ids);
        foreach ($dto->instruments as $index => &$instrument) {
            $instrument['id'] = $ids[$index]['id'];
        }
        unset($instrument);
        self::assertSame([], $service->sauvegarderPlateforme($dto, false));
        self::assertCount(2, $historique->getInstruments());
    }
}
