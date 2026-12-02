<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\User\Entity\User;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The test environment has no OPENROUTER_API_KEY, the case the app supports with its rule-based fallback.
 * "default::" turned the empty variable into null for a string argument, and /settings was a 500 (#290).
 */
#[CoversNothing]
final class SettingsPageTest extends WebTestCase
{
    public function testSettingsRenderWithoutAnOpenRouterKey(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateAdmin());

        $client->request('GET', '/settings');

        self::assertResponseIsSuccessful();
    }

    public function testNotificationLogRenders(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateAdmin());

        $client->request('GET', '/notifications');

        self::assertResponseIsSuccessful();
    }

    private function getOrCreateAdmin(): User
    {
        $repository = self::getContainer()->get(UserRepositoryInterface::class);

        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('test@example.com', 'hashed');
        }

        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);

        return $user;
    }
}
