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
 * Replays what NetNewsWire and Read You ask a Google Reader server when they sign in and sync.
 */
#[CoversNothing]
final class GoogleReaderApiTest extends WebTestCase
{
    private const string API = '/greader/reader/api/0/';

    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private User $user;

    private User $otherUser;

    private Category $category;

    private Source $source;

    private string $token;

    /**
     * @var array<string, Article>
     */
    private array $articles = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('-1 hour');

        $this->user = new User('GReader.Functional@example.com', 'x');
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->otherUser = new User('greader-functional-other@example.com', 'x');
        $this->otherUser->setRoles(['ROLE_ADMIN']);
        $this->category = new Category('GReader functional', 'greader-functional', 97, '#22C55E');
        $this->source = new Source('GReader functional feed', 'https://example.com/greader-functional.xml', $this->category, $now);
        $this->source->setSiteUrl('https://example.com/greader-functional');
        foreach ([$this->user, $this->otherUser, $this->category, $this->source] as $entity) {
            $this->em->persist($entity);
        }

        foreach (['GReader first', 'GReader second', 'GReader third', 'Greadermuted story'] as $index => $title) {
            $article = new Article($title, 'https://example.com/greader-functional/' . $index, $this->source, $now);
            $article->setCategory($this->category);
            $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 08:00:00+00:00'));
            $this->em->persist($article);
            $this->em->flush();
            $this->articles[$title] = $article;
        }

        $this->articles['GReader second']->setSummary('What the AI says.');
        $this->articles['GReader second']->setEnrichmentMethod(EnrichmentMethod::Ai);
        $this->articles['GReader second']->setContentRaw('<p>Feed text</p><script>alert(1)</script>');
        $this->em->persist(MuteRule::forKeyword($this->user, 'greadermuted', $now));
        $this->em->persist(new UserArticleRead($this->user, $this->articles['GReader first'], $now));
        $this->em->persist(new UserArticleBookmark($this->user, $this->articles['GReader third'], $now));
        $this->em->persist(new UserArticleBookmark($this->otherUser, $this->articles['GReader second'], $now));
        $this->em->flush();

        $issued = ApiToken::issueForReaderApps($this->user, 'Reader app', $now);
        self::getContainer()->get(ApiTokenRepositoryInterface::class)->save($issued->apiToken, flush: true);
        $this->token = $issued->token;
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

    public function testClientLoginTakesTheEmailAndAnApiToken(): void
    {
        $this->client->request('POST', '/greader/accounts/ClientLogin', server: [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: 'Email=someone%40example.com&Passwd=' . $this->token);
        self::assertResponseStatusCodeSame(401);
        self::assertSame("Error=BadAuthentication\n", $this->client->getResponse()->getContent());
        self::assertStringStartsWith('text/plain', (string) $this->client->getResponse()->headers->get('Content-Type'));

        $this->client->request('POST', '/greader/accounts/ClientLogin', server: [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: 'Email=GReader.Functional%40example.com&Passwd=na_wrong');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/greader/accounts/ClientLogin?Email=greader.functional%40example.com&Passwd=' . $this->token);
        self::assertResponseIsSuccessful();
        self::assertSame(\sprintf("SID=%s\nLSID=null\nAuth=%s\n", $this->token, $this->token), $this->client->getResponse()->getContent());
        self::assertNotNull(self::getContainer()->get(ApiTokenRepositoryInterface::class)->findByUser($this->user)[0]->getLastUsedAt());
    }

    public function testWithoutAValidTokenTheApiAnswersUnauthorized(): void
    {
        foreach ([[], [
            'HTTP_AUTHORIZATION' => 'GoogleLogin auth=na_' . str_repeat('0', 40),
        ], [
            'HTTP_AUTHORIZATION' => 'GoogleLogin auth=not-a-token',
        ]] as $server) {
            $this->client->request('GET', self::API . 'subscription/list?output=json', server: $server);
            self::assertResponseStatusCodeSame(401);
            self::assertSame('Unauthorized', $this->client->getResponse()->getContent());
        }
    }

    public function testAClientSyncs(): void
    {
        $first = (int) $this->articles['GReader first']->getId();
        $second = (int) $this->articles['GReader second']->getId();
        $third = (int) $this->articles['GReader third']->getId();
        $muted = (int) $this->articles['Greadermuted story']->getId();
        $feed = 'feed/' . (int) $this->source->getId();
        $label = 'user/-/label/GReader functional';

        $this->client->request('GET', self::API . 'token', server: $this->auth());
        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('/^[0-9a-f]{57}\n$/D', (string) $this->client->getResponse()->getContent());

        self::assertSame([
            'userId' => (string) $this->user->getId(),
            'userName' => 'GReader.Functional@example.com',
            'userProfileId' => (string) $this->user->getId(),
            'userEmail' => 'GReader.Functional@example.com',
        ], $this->json('user-info?output=json'));

        $tags = $this->rows($this->json('tag/list?output=json'), 'tags');
        self::assertSame([
            'id' => 'user/-/state/com.google/starred',
        ], $tags[0]);
        self::assertContains([
            'id' => $label,
            'type' => 'folder',
        ], $tags);

        self::assertContains([
            'id' => $feed,
            'title' => 'GReader functional feed',
            'categories' => [[
                'id' => $label,
                'label' => 'GReader functional',
            ]],
            'url' => 'https://example.com/greader-functional.xml',
            'htmlUrl' => 'https://example.com/greader-functional',
            'iconUrl' => '',
        ], $this->rows($this->json('subscription/list?output=json'), 'subscriptions'));

        $counts = array_column($this->rows($this->json('unread-count?output=json'), 'unreadcounts'), 'count', 'id');
        self::assertSame(2, $counts[$feed] ?? null, 'first is read, the muted one does not count');
        self::assertSame(2, $counts[$label] ?? null);
        self::assertArrayHasKey('user/-/state/com.google/reading-list', $counts);

        $unread = $this->refIds('stream/items/ids?output=json&s=user/-/state/com.google/reading-list&xt=user/-/state/com.google/read&n=1000');
        self::assertContains((string) $second, $unread);
        self::assertContains((string) $third, $unread);
        self::assertNotContains((string) $first, $unread);
        self::assertNotContains((string) $muted, $unread);
        self::assertSame([(string) $third], array_values(array_intersect($this->refIds('stream/items/ids?s=user/-/state/com.google/starred&n=1000'), array_map(strval(...), [$first, $second, $third, $muted]))));

        $this->client->request('POST', self::API . 'stream/items/contents?output=json', server: [
            ...$this->auth(),
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: \sprintf('i=%s&i=%d&i=%d&i=%s', urlencode(\sprintf('tag:google.com,2005:reader/item/%016x', $second)), $first, $muted, \sprintf('%016x', $third)));
        self::assertResponseIsSuccessful();
        $items = $this->rows($this->decode(), 'items');
        self::assertSame(array_map(static fn (int $id): string => \sprintf('tag:google.com,2005:reader/item/%016x', $id), [$second, $first, $third]), array_column($items, 'id'));
        self::assertSame([
            'direction' => 'ltr',
            'content' => '<p><strong>AI summary:</strong> What the AI says.</p><hr /><p>Feed text</p>',
        ], $items[0]['summary'] ?? null);
        self::assertSame(['user/-/state/com.google/reading-list', $label], $items[0]['categories'] ?? null, 'the other user\'s star is not ours');
        self::assertSame(['user/-/state/com.google/reading-list', $label, 'user/-/state/com.google/read'], $items[1]['categories'] ?? null);
        self::assertSame(['user/-/state/com.google/reading-list', $label, 'user/-/state/com.google/starred'], $items[2]['categories'] ?? null);
        self::assertSame(1796284800, $items[0]['published'] ?? null);
        self::assertSame([
            'streamId' => $feed,
            'title' => 'GReader functional feed',
            'htmlUrl' => 'https://example.com/greader-functional',
        ], $items[0]['origin'] ?? null);

        $page = $this->json('stream/contents/' . rawurlencode($feed) . '?output=json&n=2');
        self::assertSame($feed, $page['id']);
        self::assertSame([$third, $second], $this->itemIds($page));
        $continuation = $page['continuation'] ?? null;
        self::assertIsString($continuation);
        $page = $this->json('stream/contents/' . rawurlencode($feed) . '?n=2&c=' . $continuation);
        self::assertSame([$first], $this->itemIds($page));
        self::assertArrayNotHasKey('continuation', $page);

        $page = $this->json('stream/contents?s=' . rawurlencode($label) . '&r=o&n=1');
        self::assertSame($label, $page['id']);
        self::assertSame([$first], $this->itemIds($page));
    }

    public function testAnUnknownStreamIsABadRequest(): void
    {
        $this->client->request('GET', self::API . 'stream/items/ids?s=user/-/state/com.google/fresh', server: $this->auth());
        self::assertResponseStatusCodeSame(400);

        $this->client->request('GET', self::API . 'stream/items/ids', server: $this->auth());
        self::assertResponseStatusCodeSame(400);
    }

    public function testABearerTokenWorksToo(): void
    {
        $this->client->request('GET', self::API . 'user-info', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token,
        ]);

        self::assertResponseIsSuccessful();
    }

    /**
     * @return array<string, string>
     */
    private function auth(): array
    {
        return [
            'HTTP_AUTHORIZATION' => 'GoogleLogin auth=' . $this->token,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $path): array
    {
        $this->client->request('GET', self::API . $path, server: $this->auth());
        self::assertResponseIsSuccessful();

        return $this->decode();
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(): array
    {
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
        self::assertIsArray($answer[$key] ?? null);
        /** @var list<array<string, mixed>> $rows */
        $rows = $answer[$key];

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function refIds(string $path): array
    {
        /** @var list<string> */
        return array_column($this->rows($this->json($path), 'itemRefs'), 'id');
    }

    /**
     * @param array<string, mixed> $page
     *
     * @return list<int>
     */
    private function itemIds(array $page): array
    {
        /** @var list<string> $ids */
        $ids = array_column($this->rows($page, 'items'), 'id');

        return array_map(static fn (string $id): int => (int) hexdec(substr($id, -16)), $ids);
    }
}
