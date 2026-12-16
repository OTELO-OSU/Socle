<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DictionnaireAccessibiliteTest extends WebTestCase
{
    public function testOptionsAccessibilite(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/dictionnaire/accessibilites_instrument');

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['value' => 'libre_service', 'label' => 'Libre service'],
            ['value' => 'utilisateur_encadre', 'label' => 'Utilisateur encadrée'],
            ['value' => 'utilisateur_export', 'label' => 'Utilisateur export'],
            ['value' => 'personnel_dedie', 'label' => 'Personnel dédié'],
        ], json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
    }
}
