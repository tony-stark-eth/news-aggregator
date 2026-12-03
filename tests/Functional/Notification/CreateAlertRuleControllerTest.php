<?php

declare(strict_types=1);

namespace App\Tests\Functional\Notification;

use App\Notification\Repository\AlertRuleRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversNothing]
final class CreateAlertRuleControllerTest extends WebTestCase
{
    public function testPostWithValidTokenCreatesRule(): void
    {
        $client = self::createClient();
        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/alerts/new');
        self::assertResponseIsSuccessful();

        $name = 'Created Rule ' . uniqid();
        $client->request('POST', '/alerts/new', [
            '_token' => $crawler->filter('input[name="_token"]')->attr('value') ?? '',
            'name' => $name,
            'type' => 'keyword',
            'keywords' => 'foo, bar',
            'urgency' => 'high',
            'severity_threshold' => 5,
            'cooldown_minutes' => 60,
        ]);

        self::assertResponseRedirects('/alerts');
        $rule = self::getContainer()->get(AlertRuleRepositoryInterface::class)->findByNameAndUser($name, $user);
        self::assertNotNull($rule);
        self::assertSame(['foo', 'bar'], $rule->getKeywords());
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $client = self::createClient();
        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $name = 'Rule without token ' . uniqid();
        $client->request('POST', '/alerts/new', [
            'name' => $name,
            'type' => 'keyword',
            'keywords' => 'foo',
            'urgency' => 'medium',
            'severity_threshold' => 5,
            'cooldown_minutes' => 60,
        ]);

        self::assertResponseRedirects('/alerts/new');
        self::assertNull(self::getContainer()->get(AlertRuleRepositoryInterface::class)->findByNameAndUser($name, $user));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid CSRF token.');
    }

    public function testASeverityAboveTenIsRefusedWithTheMessage(): void
    {
        $client = self::createClient();
        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/alerts/new');
        $name = 'Too severe ' . uniqid();
        $client->request('POST', '/alerts/new', [
            '_token' => $crawler->filter('input[name="_token"]')->attr('value') ?? '',
            'name' => $name,
            'type' => 'both',
            'keywords' => 'foo',
            'urgency' => 'medium',
            'severity_threshold' => 11,
            'cooldown_minutes' => 60,
        ]);

        self::assertResponseRedirects('/alerts/new');
        self::assertNull(self::getContainer()->get(AlertRuleRepositoryInterface::class)->findByNameAndUser($name, $user));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'The minimum severity must be between 1 and 10.');
    }

    private function getOrCreateUser(): User
    {
        $repository = self::getContainer()->get(UserRepositoryInterface::class);

        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('test@example.com', 'hashed');
            $repository->save($user, flush: true);
        }

        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);

        return $user;
    }
}
