<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** CORS_ALLOW_ORIGIN vide ne doit pas revenir à « toutes les origines, avec cookies ». */
class CorsTest extends WebTestCase
{
    private ?string $precedent = null;

    protected function setUp(): void
    {
        $this->precedent = $_SERVER['CORS_ALLOW_ORIGIN'] ?? null;
    }

    protected function tearDown(): void
    {
        $_SERVER['CORS_ALLOW_ORIGIN'] = $_ENV['CORS_ALLOW_ORIGIN'] = $this->precedent;
        parent::tearDown();
    }

    private function preflight(string $origine): ?string
    {
        $client = static::createClient();
        $client->request('OPTIONS', '/api/refresh', [], [], [
            'HTTP_ORIGIN' => $origine,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        return $client->getResponse()->headers->get('Access-Control-Allow-Origin');
    }

    public function testValeurVideNAutoriseAucuneOrigine(): void
    {
        $_SERVER['CORS_ALLOW_ORIGIN'] = $_ENV['CORS_ALLOW_ORIGIN'] = '';

        $this->assertNull($this->preflight('https://attaquant.example.org'));
    }

    public function testOrigineConfigureeAutorisee(): void
    {
        $_SERVER['CORS_ALLOW_ORIGIN'] = $_ENV['CORS_ALLOW_ORIGIN'] = '^https://socle\.example\.org$';

        $this->assertSame('https://socle.example.org', $this->preflight('https://socle.example.org'));
        self::ensureKernelShutdown();
        $this->assertNull($this->preflight('https://attaquant.example.org'));
    }
}
