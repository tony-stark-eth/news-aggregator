<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Article\Entity\Article;
use App\Chat\Tool\ArticleSearchTool;
use App\Chat\Tool\ArticleSearchToolInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\ApiToken;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Repository\ApiTokenRepositoryInterface;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The MCP server over streamable HTTP with an API token (firewall `mcp`, package 13 step 1): handshake, the tool
 * list and each read tool, the token user's mute rules applied to lists.
 */
#[CoversNothing]
final class McpServerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private string $token;

    private Category $category;

    private Source $source;

    private Article $article;

    private Article $muted;

    private MuteRule $rule;

    private ?string $sessionId = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole conversation, so the search stub below stays in place.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $users->findFirst();
        if (! $user instanceof User) {
            $user = new User('mcp@example.com', 'hashed');
        }

        // access_control requires ROLE_ADMIN; a user created by another test may lack it
        $user->setRoles(['ROLE_ADMIN']);
        $users->save($user, flush: true);

        $issued = ApiToken::issue($user, 'MCP test', new \DateTimeImmutable());
        self::getContainer()->get(ApiTokenRepositoryInterface::class)->save($issued->apiToken, flush: true);
        $this->token = $issued->token;

        $this->category = new Category('MCP', 'mcp-test', 97, '#22C55E');
        $this->source = new Source('MCP Source', 'https://example.com/mcp.xml', $this->category, new \DateTimeImmutable());
        $this->article = $this->article('Assistants read the news', 'https://example.com/mcp/1', '+2 hours');
        $this->article->setSummary('What an assistant sees.');
        $this->article->setKeywords(['MCP']);
        $this->article->setSentimentScore(0.4567);
        $this->article->setContentText('The whole text.');
        $this->muted = $this->article('Mcpmuted story', 'https://example.com/mcp/2', '+1 hour');
        $this->rule = MuteRule::forKeyword($user, 'mcpmuted', new \DateTimeImmutable());
        foreach ([$this->category, $this->source, $this->article, $this->muted, $this->rule] as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();
        self::getContainer()->get(UserArticleBookmarkRepositoryInterface::class)
            ->save(new UserArticleBookmark($user, $this->article, new \DateTimeImmutable()), flush: true);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->em->createQuery('DELETE FROM ' . UserArticleBookmark::class . ' b WHERE b.article = :article')
            ->setParameter('article', $this->article->getId())->execute();
        foreach ([
            ApiToken::class => [self::getContainer()->get(ApiTokenRepositoryInterface::class)->findOneByToken($this->token)?->getId()],
            MuteRule::class => [$this->rule->getId()],
            Article::class => [$this->article->getId(), $this->muted->getId()],
            Source::class => [$this->source->getId()],
            Category::class => [$this->category->getId()],
        ] as $class => $ids) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id IN (:ids)')->setParameter('ids', $ids)->execute();
        }

        parent::tearDown();
    }

    public function testWithoutATokenTheServerAsksForOne(): void
    {
        $this->client->request('POST', '/mcp', server: $this->headers(withToken: false), content: $this->initialize());

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer');
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->token = 'na_' . str_repeat('0', 40);

        $this->client->request('POST', '/mcp', server: $this->headers(), content: $this->initialize());

        self::assertResponseStatusCodeSame(401);
    }

    public function testAClientListsTheReadTools(): void
    {
        self::assertSame('news-aggregator', $this->at($this->handshake(), 'serverInfo', 'name'));

        $tools = $this->at($this->rpc('tools/list'), 'tools');
        self::assertIsArray($tools);
        self::assertSame(['search_articles', 'latest_articles', 'get_article'], array_column($tools, 'name'));
        foreach (array_keys($tools) as $index) {
            self::assertTrue($this->at($tools, $index, 'annotations', 'readOnlyHint'));
        }
    }

    public function testLatestArticlesListsTheCategoryWithoutMutedArticles(): void
    {
        $this->handshake();

        $articles = $this->call('latest_articles', [
            'category' => 'mcp-test',
        ]);

        self::assertSame([[
            'id' => $this->article->getId(),
            'title' => 'Assistants read the news',
            'source' => 'MCP Source',
            'category' => 'mcp-test',
            'published' => $this->article->getPublishedAt()?->format(\DATE_ATOM),
            'url' => 'https://example.com/mcp/1',
            'summary' => 'What an assistant sees.',
            'keywords' => ['MCP'],
            'sentiment' => 0.46,
        ]], $articles);
        self::assertSame([$this->article->getId()], array_column($this->call('latest_articles', [
            'bookmarkedOnly' => true,
            'limit' => 50,
        ]), 'id'));
    }

    public function testAnUnknownCategoryNamesTheKnownOnes(): void
    {
        $this->handshake();

        $result = $this->rpc('tools/call', [
            'name' => 'latest_articles',
            'arguments' => [
                'category' => 'nope',
            ],
        ]);

        self::assertTrue($this->at($result, 'isError'));
        self::assertStringContainsString('mcp-test', $this->text($result));
    }

    public function testSearchKeepsTheSearchOrderAndDropsMutedArticles(): void
    {
        $ids = [(int) $this->muted->getId(), (int) $this->article->getId()];
        self::getContainer()->set(ArticleSearchTool::class, new readonly class($ids) implements ArticleSearchToolInterface {
            /**
             * @param list<int> $ids
             */
            public function __construct(
                private array $ids,
            ) {
            }

            public function search(string $query, ?int $daysBack = null, int $limit = 8): array
            {
                return array_map(static fn (int $id): array => [
                    'id' => $id,
                    'title' => '',
                    'summary' => null,
                    'keywords' => [],
                    'publishedAt' => null,
                    'url' => '',
                    'score' => 1.0,
                    'searchSource' => 'hybrid',
                ], $this->ids);
            }
        });
        $this->handshake();

        $articles = $this->call('search_articles', [
            'query' => 'assistants',
        ]);

        self::assertSame([$this->article->getId()], array_column($articles, 'id'));
        self::assertSame('hybrid', $this->at($articles, 0, 'match'));
    }

    public function testGetArticleReturnsTheTextAndTheUserState(): void
    {
        $this->handshake();

        $article = $this->call('get_article', [
            'id' => $this->article->getId(),
        ]);

        self::assertSame('The whole text.', $this->at($article, 'content'));
        self::assertTrue($this->at($article, 'bookmarked'));
        self::assertFalse($this->at($article, 'read'));

        $missing = $this->rpc('tools/call', [
            'name' => 'get_article',
            'arguments' => [
                'id' => 999999999,
            ],
        ]);
        self::assertTrue($this->at($missing, 'isError'));
        self::assertSame('There is no article with id 999999999.', $this->text($missing));
    }

    private function article(string $title, string $url, string $published): Article
    {
        $article = new Article($title, $url, $this->source, new \DateTimeImmutable());
        $article->setCategory($this->category);
        $article->setPublishedAt(new \DateTimeImmutable($published));

        return $article;
    }

    /**
     * @return array<mixed>
     */
    private function handshake(): array
    {
        $this->client->request('POST', '/mcp', server: $this->headers(), content: $this->initialize());
        self::assertResponseIsSuccessful();
        $this->sessionId = $this->client->getResponse()->headers->get('Mcp-Session-Id');
        self::assertNotNull($this->sessionId);
        $result = $this->decode()['result'] ?? null;
        self::assertIsArray($result);

        $this->client->request('POST', '/mcp', server: $this->headers(), content: json_encode([
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(202);

        return $result;
    }

    /**
     * The JSON a tool returned as its text content.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    private function call(string $tool, array $arguments): array
    {
        $result = $this->rpc('tools/call', [
            'name' => $tool,
            'arguments' => $arguments,
        ]);
        self::assertFalse($result['isError'] ?? false, $this->text($result));
        $data = json_decode($this->text($result), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<mixed>
     */
    private function rpc(string $method, array $params = []): array
    {
        $this->client->request('POST', '/mcp', server: $this->headers(), content: json_encode([
            'jsonrpc' => '2.0',
            'id' => random_int(1, \PHP_INT_MAX),
            'method' => $method,
            'params' => $params === [] ? new \stdClass() : $params,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $result = $this->decode()['result'] ?? null;
        self::assertIsArray($result, (string) $this->client->getResponse()->getContent());

        return $result;
    }

    /**
     * @return array<mixed>
     */
    private function decode(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * The value under the keys, failing when a level is missing.
     */
    private function at(mixed $data, int|string ...$keys): mixed
    {
        foreach ($keys as $key) {
            self::assertIsArray($data);
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }

        return $data;
    }

    /**
     * The text content of a tool result.
     *
     * @param array<mixed> $result
     */
    private function text(array $result): string
    {
        $text = $this->at($result, 'content', 0, 'text');
        self::assertIsString($text);

        return $text;
    }

    private function initialize(): string
    {
        return json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => new \stdClass(),
                'clientInfo' => [
                    'name' => 'phpunit',
                    'version' => '1.0',
                ],
            ],
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, string>
     */
    private function headers(bool $withToken = true): array
    {
        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
        ];
        if ($withToken) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->token;
        }

        if ($this->sessionId !== null) {
            $headers['HTTP_MCP_SESSION_ID'] = $this->sessionId;
        }

        return $headers;
    }
}
