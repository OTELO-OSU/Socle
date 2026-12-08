<?php

namespace App\Tests\Controller;

use App\Service\AuthService;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;

class ConnexionFedeConfigurationTest extends WebTestCase
{
    private ?string $serverFedeActive;
    private ?string $envFedeActive;

    protected function setUp(): void
    {
        $this->serverFedeActive = $_SERVER['FEDE_ACTIVE'] ?? null;
        $this->envFedeActive = $_ENV['FEDE_ACTIVE'] ?? null;
    }

    protected function tearDown(): void
    {
        static::ensureKernelShutdown();
        if ($this->serverFedeActive === null) {
            unset($_SERVER['FEDE_ACTIVE']);
        } else {
            $_SERVER['FEDE_ACTIVE'] = $this->serverFedeActive;
        }
        if ($this->envFedeActive === null) {
            unset($_ENV['FEDE_ACTIVE']);
        } else {
            $_ENV['FEDE_ACTIVE'] = $this->envFedeActive;
        }
        parent::tearDown();
    }

    public function testConnexionFedeDesactiveeRefuseLesEntetesFederes(): void
    {
        $_SERVER['FEDE_ACTIVE'] = $_ENV['FEDE_ACTIVE'] = 'false';
        $client = static::createClient();
        foreach ([[], [
            'HTTP_MAIL' => 'test@example.com',
            'HTTP_GIVENNAME' => 'Test',
            'HTTP_SN' => 'User',
        ]] as $headers) {
            $client->request('GET', '/api/connexionFede', [], [], $headers);
            self::assertResponseStatusCodeSame(403);
            self::assertSame([], $client->getResponse()->headers->getCookies());
            self::assertNull($client->getResponse()->headers->get('Location'));
        }
    }

    public function testConnexionFedeActiveeConserveLaRedirectionSansEntetes(): void
    {
        $_SERVER['FEDE_ACTIVE'] = $_ENV['FEDE_ACTIVE'] = 'true';
        $client = static::createClient();
        $client->request('GET', '/api/connexionFede');

        self::assertResponseStatusCodeSame(302);
        self::assertStringContainsString('/callbackCas?status=error', $client->getResponse()->headers->get('Location'));
    }

    public function testConnexionFedeActiveeTransmetLesEntetesAuService(): void
    {
        $_SERVER['FEDE_ACTIVE'] = $_ENV['FEDE_ACTIVE'] = 'true';
        $client = static::createClient();
        $authService = $this->createMock(AuthService::class);
        $authService->expects(self::once())
            ->method('connexionFede')
            ->with('test@example.com', 'Test', 'User')
            ->willReturn(['cookie' => Cookie::create('refresh_token', 'token')]);
        static::getContainer()->set(AuthService::class, $authService);

        $client->request('GET', '/api/connexionFede', [], [], [
            'HTTP_MAIL' => 'test@example.com',
            'HTTP_GIVENNAME' => 'Test',
            'HTTP_SN' => 'User',
        ]);

        self::assertResponseStatusCodeSame(302);
        self::assertStringContainsString('/callbackCas?status=success', $client->getResponse()->headers->get('Location'));
        self::assertNotNull($client->getCookieJar()->get('refresh_token'));
    }
}
