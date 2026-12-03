<?php

declare(strict_types=1);

namespace App\Tests\Functional\ReaderApi;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;
use App\Shared\ValueObject\EnrichmentMethod;
use App\Source\Entity\Source;
use App\User\Entity\ApiToken;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\ApiTokenRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A Fever client's sequence over HTTP (firewall `fever`, package 14 step 1): sign-in with md5("email:token"), groups,
 * feeds, unread ids, items by id, then marks. The user's mute rules apply; another user's state stays untouched.
 */
#[CoversNothing]
final class FeverApiTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private User $user;

    private User $otherUser;

    private Category $category;

    private Source $source;

    private string $key;

    /**
     * @var array<string, Article>
     */
    private array $articles = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('-1 hour');

        $this->user = new User('Fever.Functional@example.com', 'x');
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->otherUser = new User('fever-functional-other@example.com', 'x');
        $this->otherUser->setRoles(['ROLE_ADMIN']);
        $this->category = new Category('Fever functional', 'fever-functional', 96, '#22C55E');
        $this->source = new Source('Fever functional feed', 'https://example.com/fever-functional.xml', $this->category, $now);
        $this->source->setSiteUrl('https://example.com/fever-functional');
        foreach ([$this->user, $this->otherUser, $this->category, $this->source] as $entity) {
            $this->em->persist($entity);
        }

        foreach (['Fever first', 'Fever second', 'Fevermuted story'] as $index => $title) {
            $article = new Article($title, 'https://example.com/fever-functional/' . $index, $this->source, $now);
            $article->setCategory($this->category);
            $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 08:00:00+00:00'));
            $this->em->persist($article);
            $this->articles[$title] = $article;
        }

        $this->articles['Fever second']->setSummary('What the AI says.');
        $this->articles['Fever second']->setEnrichmentMethod(EnrichmentMethod::Ai);
        $this->articles['Fever second']->setContentRaw('<p>Feed text</p><script>alert(1)</script>');
        $this->em->persist(MuteRule::forKeyword($this->user, 'fevermuted', $now));
        $this->em->persist(new UserArticleBookmark($this->otherUser, $this->articles['Fever first'], $now));
        $this->em->flush();

        $issued = ApiToken::issueForReaderApps($this->user, 'Reader app', $now);
        self::getContainer()->get(ApiTokenRepositoryInterface::class)->save($issued->apiToken, flush: true);
        $this->key = md5('Fever.Functional@example.com:' . $issued->token);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $users = [$this->user->getId(), $this->otherUser->getId()];
        foreach ([UserArticleRead::class, UserArticleBookmark::class] as $class) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.user IN (:users)')->setParameter('users', $users)->execute();
        }

        foreach ([
            Article::class => array_map(static fn (Article $article): ?int => $article->getId(), array_values($this->articles)),
            Source::class => [$this->source->getId()],
            Category::class => [$this->category->getId()],
            User::class => $users,
        ] as $class => $ids) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id IN (:ids)')->setParameter('ids', $ids)->execute();
        }

        parent::tearDown();
    }

    public function testAWrongOrMissingKeyGetsAuthZero(): void
    {
        foreach ([[
            'api_key' => md5('Fever.Functional@example.com:na_wrong'),
        ], [
            'api_key' => 'not a key',
        ], []] as $body) {
            self::assertSame([
                'api_version' => 3,
                'auth' => 0,
            ], $this->post('?api', $body));
            self::assertResponseStatusCodeSame(200);
        }

        self::assertSame(0, $this->post('/?api', [
            'api_key' => md5('fever.functional@example.com:wrong'),
        ])['auth']);
    }

    public function testAClientSyncsAndMarks(): void
    {
        $first = (int) $this->articles['Fever first']->getId();
        $second = (int) $this->articles['Fever second']->getId();
        $muted = (int) $this->articles['Fevermuted story']->getId();

        $answer = $this->call('?api');
        self::assertSame(1, $answer['auth']);
        self::assertSame(3, $answer['api_version']);
        self::assertIsInt($answer['last_refreshed_on_time']);
        self::assertNotNull(self::getContainer()->get(ApiTokenRepositoryInterface::class)->findByUser($this->user)[0]->getLastUsedAt());

        $answer = $this->call('/?api&groups');
        self::assertContains([
            'id' => $this->category->getId(),
            'title' => 'Fever functional',
        ], $this->rows($answer, 'groups'));
        self::assertContains([
            'group_id' => $this->category->getId(),
            'feed_ids' => (string) $this->source->getId(),
        ], $this->rows($answer, 'feeds_groups'));

        $feeds = array_values(array_filter(
            $this->rows($this->call('/?api&feeds'), 'feeds'),
            fn (array $feed): bool => $feed['id'] === $this->source->getId(),
        ));
        self::assertSame('https://example.com/fever-functional.xml', $feeds[0]['url'] ?? null);
        self::assertSame('https://example.com/fever-functional', $feeds[0]['site_url'] ?? null);

        $unread = $this->ids($this->call('/?api&unread_item_ids')['unread_item_ids']);
        self::assertContains($first, $unread);
        self::assertContains($second, $unread);
        self::assertNotContains($muted, $unread, 'the mute rule applies');

        $items = $this->rows($this->call('/?api&items&with_ids=' . $second . ',' . $muted . ',' . $first), 'items');
        self::assertSame([$second, $first], array_column($items, 'id'));
        self::assertSame('<p><strong>AI summary:</strong> What the AI says.</p><hr /><p>Feed text</p>', $items[0]['html'] ?? null);
        self::assertSame([0, 0], array_column($items, 'is_read'));
        self::assertSame([0, 0], array_column($items, 'is_saved'), 'the other user\'s bookmark is not ours');
        self::assertSame(1796284800, $items[0]['created_on_time'] ?? null);

        $answer = $this->call('/?api', [
            'mark' => 'item',
            'as' => 'read',
            'id' => (string) $first,
        ]);
        self::assertNotContains($first, $this->ids($answer['unread_item_ids']));
        self::assertContains($second, $this->ids($answer['unread_item_ids']));

        $answer = $this->call('/?api', [
            'mark' => 'item',
            'as' => 'saved',
            'id' => (string) $second,
        ]);
        self::assertSame([$second], array_values(array_intersect($this->ids($answer['saved_item_ids']), [$first, $second, $muted])));

        $answer = $this->call('/?api', [
            'mark' => 'group',
            'as' => 'read',
            'id' => '0',
            'before' => (string) new \DateTimeImmutable('+1 minute')->getTimestamp(),
        ]);
        self::assertSame([], array_values(array_intersect($this->ids($answer['unread_item_ids']), [$first, $second, $muted])));

        $items = $this->rows($this->call('/?api&items&with_ids=' . $first . ',' . $second), 'items');
        self::assertSame([1, 1], array_column($items, 'is_read'));
        self::assertSame([0, 1], array_column($items, 'is_saved'));

        $this->em->clear();
        self::assertSame([], $this->em->getRepository(UserArticleRead::class)->findBy([
            'user' => $this->otherUser->getId(),
        ]), 'the other user read nothing');
        $bookmarks = $this->em->getRepository(UserArticleBookmark::class)->findBy([
            'user' => $this->otherUser->getId(),
        ]);
        self::assertCount(1, $bookmarks);
        self::assertSame($first, $bookmarks[0]->getArticle()->getId());
    }

    public function testACallWithoutApiIsRefused(): void
    {
        $this->client->request('POST', '/fever/', [
            'api_key' => $this->key,
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * A call of the signed-in client: its key plus $fields.
     *
     * @param array<string, string> $fields
     *
     * @return array<string, mixed>
     */
    private function call(string $query, array $fields = []): array
    {
        return $this->post($query, $fields + [
            'api_key' => $this->key,
        ]);
    }

    /**
     * @param array<string, string> $body
     *
     * @return array<string, mixed>
     */
    private function post(string $query, array $body): array
    {
        $this->client->request('POST', '/fever' . $query, $body);
        self::assertSame('application/json', $this->client->getResponse()->headers->get('Content-Type'));
        /** @var array<string, mixed> $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $answer;
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return list<array<string, mixed>>
     */
    private function rows(array $answer, string $key): array
    {
        $rows = $answer[$key] ?? null;
        self::assertIsArray($rows);

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @return list<int>
     */
    private function ids(mixed $list): array
    {
        self::assertIsString($list);

        return $list === '' ? [] : array_map(intval(...), explode(',', $list));
    }
}
