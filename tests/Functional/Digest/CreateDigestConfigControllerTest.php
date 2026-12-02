<?php

declare(strict_types=1);

namespace App\Tests\Functional\Digest;

use App\Digest\Repository\DigestConfigRepository;
use App\Digest\Repository\DigestConfigRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversNothing]
final class CreateDigestConfigControllerTest extends WebTestCase
{
    public function testGetRendersForm(): void
    {
        $client = self::createClient();

        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('GET', '/digests/new');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="name"]');
        self::assertSelectorExists('input[name="schedule"]');
        self::assertSelectorTextContains('[data-schedule-description]', 'Every day at 08:00');
        self::assertSelectorCount(4, '[data-schedule-preset]');
    }

    public function testPostWithInvalidScheduleIsRejected(): void
    {
        $client = self::createClient();

        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('POST', '/digests/new', [
            '_token' => $this->getCsrfToken($client),
            'name' => 'Broken schedule digest',
            'schedule' => 'every morning',
        ]);

        self::assertResponseRedirects('/digests/new');
        self::assertNull($this->getDigestConfigRepository()->findByNameAndUser('Broken schedule digest', $user));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not a valid cron expression');
    }

    public function testSchedulePreviewDescribesTheExpression(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateUser());

        $client->request('GET', '/digests/schedule-preview', [
            'schedule' => '0 7 * * 1-5',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-schedule-description]', 'Weekdays at 07:00');

        $client->request('GET', '/digests/schedule-preview', [
            'schedule' => '61 8 * * *',
        ]);

        self::assertSelectorExists('[data-schedule-invalid]');
    }

    public function testPostCreatesConfigAndRedirects(): void
    {
        $client = self::createClient();

        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('POST', '/digests/new', [
            '_token' => $this->getCsrfToken($client),
            'name' => 'Daily Tech Summary',
            'schedule' => '0 8 * * *',
            'article_limit' => 15,
            'enabled' => '1',
        ]);

        self::assertResponseRedirects('/digests');

        $repository = $this->getDigestConfigRepository();
        $config = $repository->findByNameAndUser('Daily Tech Summary', $user);

        self::assertNotNull($config);
        self::assertSame('0 8 * * *', $config->getSchedule());
        self::assertSame(15, $config->getArticleLimit());
        self::assertTrue($config->isEnabled());
    }

    public function testPostWithEmptyNameShowsError(): void
    {
        $client = self::createClient();

        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('POST', '/digests/new', [
            '_token' => $this->getCsrfToken($client),
            'name' => '',
            'schedule' => '0 8 * * *',
        ]);

        self::assertResponseRedirects('/digests/new');
    }

    public function testPostWithEmptyScheduleShowsError(): void
    {
        $client = self::createClient();

        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('POST', '/digests/new', [
            '_token' => $this->getCsrfToken($client),
            'name' => 'Test Digest',
            'schedule' => '',
        ]);

        self::assertResponseRedirects('/digests/new');
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $client = self::createClient();

        $user = $this->getOrCreateUser();
        $client->loginUser($user);

        $client->request('POST', '/digests/new', [
            'name' => 'Digest without token',
            'schedule' => '0 8 * * *',
        ]);

        self::assertResponseRedirects('/digests/new');
        self::assertNull($this->getDigestConfigRepository()->findByNameAndUser('Digest without token', $user));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid CSRF token.');
    }

    private function getCsrfToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/digests/new');

        return $crawler->filter('input[name="_token"]')->attr('value') ?? '';
    }

    private function getOrCreateUser(): User
    {
        /** @var UserRepository $repository */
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

    private function getDigestConfigRepository(): DigestConfigRepository
    {
        /** @var DigestConfigRepository $repository */
        $repository = self::getContainer()->get(DigestConfigRepositoryInterface::class);

        return $repository;
    }
}
