<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\User\Entity\User;
use App\User\Repository\UserArticleReadRepositoryInterface;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversNothing]
final class MarkAllReadControllerTest extends WebTestCase
{
    public function testHtmxRequestMarksEverythingReadAndReloadsThePage(): void
    {
        $client = self::createClient();
        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('POST', '/articles/read-all', server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => $this->tokenFromDashboard($client),
        ]);

        self::assertResponseIsSuccessful();
        // A reload updates the unread counts of the header and the category chips as well (#285)
        self::assertResponseHeaderSame('HX-Refresh', 'true');
        $reads = self::getContainer()->get(UserArticleReadRepositoryInterface::class);
        self::assertSame(0, $reads->countUnreadByCategory($user)['total']);
        // Nothing left to mark, and no duplicate rows
        self::assertSame(0, $reads->markAllReadForUser($user, new \DateTimeImmutable('2026-01-01 00:00:00')));
    }

    public function testHtmxRequestWithoutTokenIsRefused(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateUser());

        $client->request('POST', '/articles/read-all', server: [
            'HTTP_HX_REQUEST' => 'true',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertResponseNotHasHeader('HX-Refresh');
    }

    public function testFormPostRedirectsToTheDashboard(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateUser());

        $client->request('POST', '/articles/read-all', [
            '_token' => $this->tokenFromDashboard($client),
        ]);

        self::assertResponseRedirects('/');
    }

    private function tokenFromDashboard(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/');
        $headers = json_decode((string) $crawler->filter('[data-mark-all-read]')->attr('hx-headers'), true);
        self::assertIsArray($headers);
        $token = $headers['X-CSRF-Token'] ?? null;
        self::assertIsString($token);

        return $token;
    }

    private function getOrCreateUser(): User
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
