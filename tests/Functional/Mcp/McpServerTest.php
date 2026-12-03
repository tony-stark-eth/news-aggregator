<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Article\Entity\Article;
use App\Chat\Tool\ArticleSearchTool;
use App\Chat\Tool\ArticleSearchToolInterface;
use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Notification\Entity\AlertRule;
use App\Notification\Entity\NotificationLog;
use App\Notification\Repository\AlertRuleRepositoryInterface;
use App\Notification\ValueObject\AlertRuleType;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\ApiToken;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\ApiTokenRepositoryInterface;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The MCP server over streamable HTTP with an API token (firewall `mcp`, package 13 steps 1 to 3): handshake, the
 * tool list, each read tool, the token user's mute rules applied to lists, the write tools (bookmarks, read marks,
 * alert rules), which only ever touch the token user's own rows, and the alert match and digest tools, which only
 * show the token user's.
 */
#[CoversNothing]
final class McpServerTest extends WebTestCase
{
    private const string OTHER_RULE_NAME = 'MCP other rule';

    private const string OWN_RULE_NAME = 'MCP own rule';

    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private string $token;

    private Category $category;

    private Source $source;

    private Article $article;

    private Article $muted;

    private MuteRule $rule;

    private User $user;

    private User $otherUser;

    private AlertRule $otherRule;

    private ?string $sessionId = null;

    /**
     * Rows the test created, as [class, id], deleted in reverse order.
     *
     * @var list<array{class-string, int|null}>
     */
    private array $created = [];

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
        $this->user = $user;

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

        // another user with their own bookmark and rule: the write tools must leave them alone
        $this->otherUser = new User('mcp-other@example.com', 'hashed');
        $users->save($this->otherUser, flush: true);
        self::getContainer()->get(UserArticleBookmarkRepositoryInterface::class)
            ->save(new UserArticleBookmark($this->otherUser, $this->article, new \DateTimeImmutable()), flush: true);
        $this->otherRule = new AlertRule(self::OTHER_RULE_NAME, AlertRuleType::Keyword, $this->otherUser, new \DateTimeImmutable());
        $this->otherRule->setKeywords(['other']);
        self::getContainer()->get(AlertRuleRepositoryInterface::class)->save($this->otherRule, flush: true);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        foreach (array_reverse($this->created) as [$class, $id]) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id = :id')->setParameter('id', $id)->execute();
        }

        foreach ([UserArticleBookmark::class, UserArticleRead::class] as $class) {
            $this->em->createQuery('DELETE FROM ' . $class . ' b WHERE b.article = :article')
                ->setParameter('article', $this->article->getId())->execute();
        }

        $this->em->createQuery('DELETE FROM ' . AlertRule::class . ' r WHERE r.name IN (:names)')
            ->setParameter('names', [self::OWN_RULE_NAME, self::OTHER_RULE_NAME])->execute();
        foreach ([
            ApiToken::class => [self::getContainer()->get(ApiTokenRepositoryInterface::class)->findOneByToken($this->token)?->getId()],
            MuteRule::class => [$this->rule->getId()],
            Article::class => [$this->article->getId(), $this->muted->getId()],
            Source::class => [$this->source->getId()],
            Category::class => [$this->category->getId()],
            User::class => [$this->otherUser->getId()],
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

    public function testAClientListsTheReadAndWriteTools(): void
    {
        self::assertSame('news-aggregator', $this->at($this->handshake(), 'serverInfo', 'name'));

        $tools = $this->at($this->rpc('tools/list'), 'tools');
        self::assertIsArray($tools);
        $names = array_column($tools, 'name');
        sort($names);
        self::assertSame(['bookmark_article', 'create_alert_rule', 'get_article', 'latest_articles', 'latest_digest', 'list_alert_rules', 'mark_read', 'recent_alert_matches', 'search_articles'], $names);

        $readOnly = ['search_articles', 'latest_articles', 'get_article', 'list_alert_rules', 'recent_alert_matches', 'latest_digest'];
        foreach (array_keys($tools) as $index) {
            $name = $this->at($tools, $index, 'name');
            self::assertIsString($name);
            self::assertSame(\in_array($name, $readOnly, true), $this->at($tools, $index, 'annotations', 'readOnlyHint'), $name);
        }
    }

    public function testRemovingABookmarkLeavesTheBookmarkOfAnotherUser(): void
    {
        $this->handshake();
        $bookmarks = self::getContainer()->get(UserArticleBookmarkRepositoryInterface::class);

        $result = $this->call('bookmark_article', [
            'id' => $this->article->getId(),
            'bookmarked' => false,
        ]);

        self::assertSame([
            'id' => $this->article->getId(),
            'title' => 'Assistants read the news',
            'bookmarked' => false,
            'changed' => true,
        ], $result);
        $this->em->clear();
        self::assertNull($bookmarks->findByUserAndArticle($this->user, $this->article));
        self::assertNotNull($bookmarks->findByUserAndArticle($this->otherUser, $this->article));
        self::assertFalse($this->at($this->call('bookmark_article', [
            'id' => $this->article->getId(),
            'bookmarked' => false,
        ]), 'changed'));
    }

    public function testMarkReadMarksOnlyForTheTokenUser(): void
    {
        $this->handshake();
        $reads = self::getContainer()->get(UserArticleReadRepositoryInterface::class);
        $id = (int) $this->article->getId();

        $first = $this->call('mark_read', [
            'ids' => [$id, 999999999],
        ]);
        $second = $this->call('mark_read', [
            'ids' => [$id],
        ]);

        self::assertSame([
            'marked' => [$id],
            'alreadyRead' => [],
            'unknown' => [999999999],
        ], $first);
        self::assertSame([
            'marked' => [],
            'alreadyRead' => [$id],
            'unknown' => [],
        ], $second);
        $this->em->clear();
        self::assertSame([
            $id => true,
        ], $reads->findReadArticleIdsForUser($this->user, [$id]));
        self::assertSame([], $reads->findReadArticleIdsForUser($this->otherUser, [$id]));
    }

    public function testAlertRulesAreListedAndCreatedForTheTokenUserOnly(): void
    {
        $this->handshake();

        $created = $this->call('create_alert_rule', [
            'name' => self::OWN_RULE_NAME,
            'keywords' => ['chips', 'fabs'],
            'type' => 'both',
            'severityThreshold' => 8,
            'contextPrompt' => 'Only big news',
        ]);

        self::assertSame(self::OWN_RULE_NAME, $created['name']);
        self::assertSame('both', $created['type']);
        self::assertSame(['chips', 'fabs'], $created['keywords']);
        self::assertSame(8, $created['severityThreshold']);
        self::assertSame(60, $created['cooldownMinutes']);
        self::assertSame('Only big news', $created['contextPrompt']);
        $this->em->clear();
        $createdId = $this->at($created, 'id');
        self::assertIsInt($createdId);
        $stored = self::getContainer()->get(AlertRuleRepositoryInterface::class)->findById($createdId);
        self::assertNotNull($stored);
        self::assertSame($this->user->getId(), $stored->getUser()->getId());

        $listed = $this->call('list_alert_rules', []);
        $ids = array_column($listed, 'id');
        self::assertContains($createdId, $ids);
        self::assertNotContains($this->otherRule->getId(), $ids);
        self::assertNotContains(self::OTHER_RULE_NAME, array_column($listed, 'name'));

        // the same name again is refused, the other user's rule does not matter
        $duplicate = $this->callError('create_alert_rule', [
            'name' => self::OWN_RULE_NAME,
            'keywords' => ['x'],
        ]);
        self::assertSame(\sprintf('There is already an alert rule named "%s" (id %d).', self::OWN_RULE_NAME, $createdId), $duplicate);
    }

    public function testAlertMatchesAreThoseOfTheTokenUserOnly(): void
    {
        $own = new AlertRule('MCP match rule', AlertRuleType::Keyword, $this->user, new \DateTimeImmutable());
        $this->persistAll([$own]);
        $ownMatch = new NotificationLog($own, $this->article, 'keyword', true, new \DateTimeImmutable('+1 hour'));
        $otherMatch = new NotificationLog($this->otherRule, $this->article, 'keyword', true, new \DateTimeImmutable('+2 hours'));
        $this->persistAll([$ownMatch, $otherMatch]);
        $this->handshake();

        $matches = $this->call('recent_alert_matches', [
            'limit' => 50,
        ]);

        $ids = array_column($matches, 'id');
        self::assertContains($ownMatch->getId(), $ids);
        self::assertNotContains($otherMatch->getId(), $ids);
        $index = array_search($ownMatch->getId(), $ids, true);
        self::assertIsInt($index);
        $first = $matches[$index];
        self::assertSame('MCP match rule', $this->at($first, 'rule', 'name'));
        self::assertSame($own->getId(), $this->at($first, 'rule', 'id'));
        self::assertSame('sent', $this->at($first, 'delivery'));
        self::assertSame($this->article->getId(), $this->at($first, 'article', 'id'));
    }

    public function testLatestDigestIsTheNewestOfTheTokenUserAndNeverAnotherUsers(): void
    {
        $config = new DigestConfig('MCP morning', '0 7 * * *', $this->user, new \DateTimeImmutable());
        $otherConfig = new DigestConfig('MCP foreign', '0 7 * * *', $this->otherUser, new \DateTimeImmutable());
        $this->persistAll([$config, $otherConfig]);
        $mine = new DigestLog($config, new \DateTimeImmutable('+1 hour'), 3, "## Chips\n\nA fab stops.", true);
        $theirs = new DigestLog($otherConfig, new \DateTimeImmutable('+2 hours'), 9, 'Not yours.', true);
        $this->persistAll([$mine, $theirs]);
        $this->handshake();

        $text = $this->callText('latest_digest', []);

        self::assertStringStartsWith("# MCP morning\n\nGenerated ", $text);
        self::assertStringContainsString(' from 3 articles: http://localhost/digests/log/' . (int) $mine->getId() . "\n\n## Chips\n\nA fab stops.\n", $text);
        self::assertStringNotContainsString('Not yours.', $text);
        self::assertSame($text, $this->callText('latest_digest', [
            'name' => ' MCP morning ',
        ]));
        self::assertSame('You have no digest named "MCP foreign".', $this->callError('latest_digest', [
            'name' => 'MCP foreign',
        ]));
    }

    public function testASeverityOutsideTheSchemaIsAProtocolError(): void
    {
        $this->handshake();

        $response = $this->rpcRaw('tools/call', [
            'name' => 'create_alert_rule',
            'arguments' => [
                'name' => self::OWN_RULE_NAME,
                'keywords' => ['x'],
                'type' => 'both',
                'severityThreshold' => 11,
            ],
        ]);

        self::assertArrayNotHasKey('result', $response);
        self::assertSame(-32602, $this->at($response, 'error', 'code'));
        $this->em->clear();
        self::assertNull(self::getContainer()->get(AlertRuleRepositoryInterface::class)->findByNameAndUser(self::OWN_RULE_NAME, $this->user));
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

    /**
     * @param list<object> $entities
     */
    private function persistAll(array $entities): void
    {
        foreach ($entities as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();
        foreach ($entities as $entity) {
            $id = $this->em->getClassMetadata($entity::class)->getIdentifierValues($entity)['id'] ?? null;
            $this->created[] = [$entity::class, \is_int($id) ? $id : null];
        }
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
     * The raw text a tool returned.
     *
     * @param array<string, mixed> $arguments
     */
    private function callText(string $tool, array $arguments): string
    {
        $result = $this->rpc('tools/call', [
            'name' => $tool,
            'arguments' => $arguments,
        ]);
        self::assertFalse($result['isError'] ?? false, $this->text($result));

        return $this->text($result);
    }

    /**
     * The message of a tool that failed with isError.
     *
     * @param array<string, mixed> $arguments
     */
    private function callError(string $tool, array $arguments): string
    {
        $result = $this->rpc('tools/call', [
            'name' => $tool,
            'arguments' => $arguments,
        ]);
        self::assertTrue($this->at($result, 'isError'));

        return $this->text($result);
    }

    /**
     * The whole JSON-RPC response, whether it holds a result or an error.
     *
     * @param array<string, mixed> $params
     *
     * @return array<mixed>
     */
    private function rpcRaw(string $method, array $params): array
    {
        $this->client->request('POST', '/mcp', server: $this->headers(), content: json_encode([
            'jsonrpc' => '2.0',
            'id' => random_int(1, \PHP_INT_MAX),
            'method' => $method,
            'params' => $params,
        ], \JSON_THROW_ON_ERROR));

        return $this->decode();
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
