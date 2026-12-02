<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use Symfony\Component\Panther\Client;

/**
 * Logs in as the demo user and waits until the browser has left the login page.
 *
 * submitForm() returns before the redirect after the login has finished; a request sent right after it
 * can be overtaken by that redirect, so the test then reads the dashboard instead of its own page.
 */
trait LogsInTrait
{
    private static function logIn(): Client
    {
        $client = self::createPantherClient([
            'external_base_uri' => 'https://localhost',
        ]);
        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => 'demo@localhost',
            '_password' => 'demo',
        ]);
        $client->wait()->until(static fn (): bool => ! str_contains($client->getCurrentURL(), '/login'));

        return $client;
    }
}
