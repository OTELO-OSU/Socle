<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Derrière Apache, les limites de débit doivent s'appliquer à l'IP du visiteur (X-Forwarded-For),
 * pas à celle du proxy, et seulement si le proxy fait partie de TRUSTED_PROXIES.
 */
class ProxyLimiteDebitTest extends WebTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        parent::tearDown();
    }

    private function envoyerContact($client, string $ipVisiteur): int
    {
        $client->request('POST', '/api/contact', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '172.18.0.1', // passerelle Docker vue par php-fpm
            'HTTP_X_FORWARDED_FOR' => $ipVisiteur,
        ], json_encode(['nom' => 'Martin', 'prenom' => 'Claire', 'email' => 'claire@example.org', 'message' => 'Bonjour']));

        return $client->getResponse()->getStatusCode();
    }

    public function testAvecProxyDeConfianceChaqueVisiteurASaPropreLimite(): void
    {
        $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = 'PRIVATE_SUBNETS';
        $client = static::createClient();
        $visiteurA = '203.0.113.' . random_int(1, 250);
        $visiteurB = '198.51.100.' . random_int(1, 250);

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(200, $this->envoyerContact($client, $visiteurA));
        }
        $this->assertSame(429, $this->envoyerContact($client, $visiteurA), 'le visiteur A a atteint sa limite');
        $this->assertSame(200, $this->envoyerContact($client, $visiteurB), 'le visiteur B n\'est pas bloqué par A');
    }

    public function testSansProxyDeConfianceLEnTeteNEstPasCru(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/contact', [], [], [
            'REMOTE_ADDR' => '172.18.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]);

        $this->assertSame('172.18.0.1', $client->getRequest()->getClientIp());
    }

    /** Limite par compte : une fois le compteur du compte épuisé, même un bon mot de passe depuis une autre IP est refusé. */
    public function testLimiteParCompteMemeDepuisUneAutreIp(): void
    {
        $client = static::createClient();
        $compte = 'verrou-' . bin2hex(random_bytes(4)) . '@example.org';
        /** @var \Symfony\Component\RateLimiter\RateLimiterFactoryInterface $fabrique */
        $fabrique = static::getContainer()->get('limiter.login_compte');
        $limiteur = $fabrique->create('compte-' . hash('sha256', $compte));
        $limiteur->consume(100000); // tous les essais du compte consommés (limite de l'environnement de test)

        $client->request('POST', '/api/connexion', [], [], [
            'REMOTE_ADDR' => '192.0.2.77',
            'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode(strtoupper($compte) . ':mauvais'),
        ]);
        $this->assertSame(429, $client->getResponse()->getStatusCode(), 'casse de l\'email ignorée');

        $client->request('POST', '/api/connexion', [], [], [
            'REMOTE_ADDR' => '192.0.2.78',
            'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('autre-' . $compte . ':mauvais'),
        ]);
        $this->assertNotSame(429, $client->getResponse()->getStatusCode(), 'les autres comptes ne sont pas bloqués');
    }
}
