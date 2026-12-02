<?php

declare(strict_types=1);

namespace App\Tests\Functional\Source;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversNothing]
final class CreateSourceControllerTest extends WebTestCase
{
    public function testPostWithValidTokenCreatesSource(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateUser());
        $category = $this->getOrCreateCategory();

        $crawler = $client->request('GET', '/sources/new');
        self::assertResponseIsSuccessful();

        $feedUrl = 'https://create-test-' . uniqid() . '.example.com/feed.xml';
        $client->request('POST', '/sources/new', [
            '_token' => $crawler->filter('input[name="_token"]')->attr('value') ?? '',
            'name' => 'Created Source',
            'feed_url' => $feedUrl,
            'category_id' => $category->getId(),
        ]);

        self::assertResponseRedirects('/sources');
        self::assertNotNull(self::getContainer()->get(SourceRepositoryInterface::class)->findByFeedUrl($feedUrl));
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $client = self::createClient();
        $client->loginUser($this->getOrCreateUser());
        $category = $this->getOrCreateCategory();

        $feedUrl = 'https://create-test-notoken-' . uniqid() . '.example.com/feed.xml';
        $client->request('POST', '/sources/new', [
            'name' => 'Source without token',
            'feed_url' => $feedUrl,
            'category_id' => $category->getId(),
        ]);

        self::assertResponseRedirects('/sources/new');
        self::assertNull(self::getContainer()->get(SourceRepositoryInterface::class)->findByFeedUrl($feedUrl));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid CSRF token.');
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

    private function getOrCreateCategory(): Category
    {
        $repository = self::getContainer()->get(CategoryRepositoryInterface::class);

        $categories = $repository->findAll();
        if ($categories !== []) {
            return $categories[0];
        }

        $category = new Category('Test Category', 'test-cat', 0, '#000000');
        $repository->save($category, flush: true);

        return $category;
    }
}
