<?php

namespace App\Tests\Controller;

use App\Service\TableauDeBordImportService;
use App\Service\TableauDeBordService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class TableauDeBordControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testDonneesTransmetLAnnee(): void
    {
        $service = $this->createMock(TableauDeBordService::class);
        $service->expects($this->once())->method('getDonnees')->with(2025)->willReturn(['plateformes' => []]);
        static::getContainer()->set(TableauDeBordService::class, $service);

        $this->client->request('GET', '/api/tableau-de-bord/donnees?annee=2025');

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['plateformes' => []], json_decode($this->client->getResponse()->getContent(), true));
    }

    public function testDonneesSansAnneePrendLaDerniere(): void
    {
        $service = $this->createMock(TableauDeBordService::class);
        $service->expects($this->once())->method('getDonnees')->with(null)->willReturn([]);
        static::getContainer()->set(TableauDeBordService::class, $service);

        $this->client->request('GET', '/api/tableau-de-bord/donnees');

        $this->assertResponseStatusCodeSame(200);
    }

    public function testDonneesSansLesPlateformesMoissonnees(): void
    {
        $service = $this->createMock(TableauDeBordService::class);
        $service->expects($this->once())->method('getDonnees')->with(null, false)->willReturn([]);
        static::getContainer()->set(TableauDeBordService::class, $service);

        $this->client->request('GET', '/api/tableau-de-bord/donnees?moissonnees=0');

        $this->assertResponseStatusCodeSame(200);
    }

    public function testPointAccesMachineTransmetLesIdentifiantsEtLAnnee(): void
    {
        $service = $this->createMock(TableauDeBordService::class);
        $service->expects($this->once())->method('getDonneesPourMachine')->with('client-123', 'secret:avec:deux-points', 2024)->willReturn(['version' => 1]);
        static::getContainer()->set(TableauDeBordService::class, $service);

        $this->client->request('GET', '/api/hmt/tableau-de-bord?annee=2024', [], [], [
            'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('client-123:secret:avec:deux-points'),
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['version' => 1], json_decode($this->client->getResponse()->getContent(), true));
    }

    public function testPointAccesMachineExigeDesIdentifiants(): void
    {
        $this->client->request('GET', '/api/hmt/tableau-de-bord');
        $this->assertResponseStatusCodeSame(400);

        $this->client->request('GET', '/api/hmt/tableau-de-bord', [], [], ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('sans-deux-points')]);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testPointAccesMachineRefuseDesIdentifiantsInconnus(): void
    {
        $this->client->request('GET', '/api/hmt/tableau-de-bord', [], [], [
            'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('inconnu:mauvais'),
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testDonneesRejetteUneAnneeInvalide(): void
    {
        $this->client->request('GET', '/api/tableau-de-bord/donnees?annee=abc');

        $this->assertResponseStatusCodeSame(400);
    }

    public function testDonneesExigeUneAuthentification(): void
    {
        $this->client->request('GET', '/api/tableau-de-bord/donnees');

        $this->assertResponseStatusCodeSame(401);
    }

    public function testImportTransmetLeFichierEtLeModeSimulation(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'tdb');
        file_put_contents($chemin, "email;genre\n");
        $fichier = new UploadedFile($chemin, 'personnels.csv', 'text/csv', null, true);

        $import = $this->createMock(TableauDeBordImportService::class);
        $import->expects($this->once())->method('importer')
            ->with('personnels', $this->isInstanceOf(UploadedFile::class), true)
            ->willReturn(['lignesImportees' => 0]);
        static::getContainer()->set(TableauDeBordImportService::class, $import);

        $this->client->request('POST', '/api/admin/tableau-de-bord/import/personnels?simulation=1', [], ['fichier' => $fichier]);

        $this->assertResponseStatusCodeSame(200);
    }

    public function testImportReserveAuxAdministrateurs(): void
    {
        $this->client->request('GET', '/api/admin/tableau-de-bord/imports');

        $this->assertResponseStatusCodeSame(403);
    }
}
