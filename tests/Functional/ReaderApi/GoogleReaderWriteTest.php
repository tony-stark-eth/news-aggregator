<?php

declare(strict_types=1);

namespace App\Tests\Functional\ReaderApi;

use App\Article\Entity\Article;
use App\ReaderApi\Controller\GoogleReader\UnsupportedWriteController;
use App\Shared\Entity\Category;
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
 * Replays the write calls of NetNewsWire (`ReaderAPICaller.swift`: form body `T=…&i=<long id>&…&a|r=<state>`, up to
 * 1000 ids, the token without its line break) and Read You (`GoogleReaderAPI.kt`: `?output=json`, decimal ids, up to
 * 500, `T` last and as `/token` returned it, with the line break; `mark-all-as-read` with `s` and `ts`).
 */
#[CoversNothing]
final class GoogleReaderWriteTest extends WebTestCase
{
    private const string API = '/greader/reader/api/0/';

    private const string READING_LIST = 'user/-/state/com.google/reading-list';

    private const string READ = 'user/-/state/com.google/read';

    private const string STARRED = 'user/-/state/com.google/starred';

    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private User $user;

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
        $now = new \DateTimeImmutable();

        $this->user = new User('GReader.Write@example.com', 'x');
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->category = new Category('GReader write', 'greader-write', 96, '#22C55E');
        $this->source = new Source('GReader write feed', 'https://example.com/greader-write.xml', $this->category, $now);
        foreach ([$this->user, $this->category, $this->source] as $entity) {
            $this->em->persist($entity);
        }

        foreach ([
            'old' => '-3 hours',
            'middle' => '-2 hours',
            'new' => '-10 minutes',
            'Greaderwritemuted' => '-2 hours',
        ] as $title => $fetched) {
            $article = new Article($title, 'https://example.com/greader-write/' . $title, $this->source, $now->modify($fetched));
            $article->setCategory($this->category);
            $this->em->persist($article);
            $this->em->flush();
            $this->articles[$title] = $article;
        }

        $this->em->persist(MuteRule::forKeyword($this->user, 'greaderwritemuted', $now));
        $this->em->flush();

        $issued = ApiToken::issueForReaderApps($this->user, 'Reader app', $now);
        self::getContainer()->get(ApiTokenRepositoryInterface::class)->save($issued->apiToken, flush: true);
        $this->token = $issued->token;
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        foreach ([UserArticleRead::class, UserArticleBookmark::class, MuteRule::class, ApiToken::class] as $class) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.user = :user')->setParameter('user', $this->user->getId())->execute();
        }

        foreach ([
            Article::class => array_map(static fn (Article $article): ?int => $article->getId(), array_values($this->articles)),
            Source::class => [$this->source->getId()],
            Category::class => [$this->category->getId()],
            User::class => [$this->user->getId()],
        ] as $class => $ids) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id IN (:ids)')->setParameter('ids', $ids)->execute();
        }

        parent::tearDown();
    }

    public function testNetNewsWireSyncsItsState(): void
    {
        $this->client->request('POST', '/greader/accounts/ClientLogin', server: [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: 'Email=GReader.Write%40example.com&Passwd=' . $this->token);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Auth=' . $this->token . "\n", (string) $this->client->getResponse()->getContent());
        $actionToken = rtrim($this->actionToken(), "\n");
        self::assertSame($this->ids('old', 'middle', 'new'), $this->own('stream/items/ids?n=1000&output=json&s=' . self::READING_LIST . '&xt=' . self::READ));
        self::assertSame([], $this->own('stream/items/ids?n=1000&output=json&s=' . self::STARRED));

        $this->editTag(\sprintf('T=%s&%s&a=%s', $actionToken, $this->longIds('old', 'middle', 'Greaderwritemuted'), self::READ));
        $this->editTag(\sprintf('T=%s&%s&a=%s', $actionToken, $this->longIds('new'), self::STARRED));
        $this->editTag(\sprintf('T=%s&%s&r=%s', $actionToken, $this->longIds('middle'), self::READ));

        self::assertSame($this->ids('middle', 'new'), $this->own('stream/items/ids?n=1000&output=json&s=' . self::READING_LIST . '&xt=' . self::READ));
        self::assertSame($this->ids('new'), $this->own('stream/items/ids?n=1000&output=json&s=' . self::STARRED));
        self::assertFalse($this->isRead('Greaderwritemuted'), 'a muted article is not the app\'s to mark');

        $this->editTag(\sprintf('T=%s&%s&r=%s', $actionToken, $this->longIds('new'), self::STARRED));
        self::assertSame([], $this->own('stream/items/ids?n=1000&output=json&s=' . self::STARRED));
    }

    public function testReadYouSyncsItsState(): void
    {
        $this->client->request('POST', '/greader/accounts/ClientLogin', server: [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: 'output=json&Email=GReader.Write%40example.com&Passwd=' . $this->token . '&client=ReadYou&accountType=HOSTED_OR_GOOGLE&service=reader');
        self::assertResponseIsSuccessful();
        $actionToken = rawurlencode($this->actionToken());
        self::assertStringEndsWith('%0A', $actionToken, 'Read You keeps the line break');
        self::assertSame($this->ids('old', 'middle', 'new'), $this->own('stream/items/ids?output=json&s=' . self::READING_LIST . '&xt=' . self::READ . '&n=1000'));

        $this->editTag(\sprintf('%s&a=%s&T=%s', $this->decimalIds('old', 'middle'), self::READ, $actionToken), '?output=json');
        $this->editTag(\sprintf('%s&a=%s&T=%s', $this->decimalIds('old'), self::STARRED, $actionToken), '?output=json');
        $this->editTag(\sprintf('%s&r=%s&T=%s', $this->decimalIds('middle'), self::READ, $actionToken), '?output=json');
        self::assertSame($this->ids('old'), $this->own('stream/items/ids?output=json&s=' . self::READ . '&n=1000'));
        self::assertSame($this->ids('old'), $this->own('stream/items/ids?output=json&s=' . self::STARRED . '&n=1000'));

        $oneHourAgo = new \DateTimeImmutable('-1 hour')->format('Uu');
        $this->post('mark-all-as-read?output=json', \sprintf('s=%s&ts=%s&T=%s', rawurlencode('feed/' . (int) $this->source->getId()), $oneHourAgo, $actionToken));
        self::assertResponseIsSuccessful();
        self::assertSame('OK', $this->client->getResponse()->getContent());
        self::assertSame($this->ids('new'), $this->own('stream/items/ids?output=json&s=' . self::READING_LIST . '&xt=' . self::READ . '&n=1000'), 'new came after ts');
        self::assertTrue($this->isRead('Greaderwritemuted'), 'mark-all-as-read ignores mute rules like Mark all read');
    }

    public function testALabelIsMarkedReadUpToNowWithoutTs(): void
    {
        $this->post('mark-all-as-read', \sprintf('s=%s&T=%s', rawurlencode('user/-/label/GReader write'), $this->actionToken()));

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->own('stream/items/ids?s=' . self::READING_LIST . '&xt=' . self::READ . '&n=1000'));
    }

    public function testMarkAllAsReadNeedsTheReadingListAFeedOrALabel(): void
    {
        $this->post('mark-all-as-read', \sprintf('s=%s&T=%s', self::STARRED, $this->actionToken()));
        self::assertResponseStatusCodeSame(400);

        $this->post('mark-all-as-read', \sprintf('s=%s&ts=yesterday&T=%s', self::READING_LIST, $this->actionToken()));
        self::assertResponseStatusCodeSame(400);

        self::assertSame($this->ids('old', 'middle', 'new'), $this->own('stream/items/ids?s=' . self::READING_LIST . '&xt=' . self::READ . '&n=1000'));
    }

    public function testWriteCallsWithoutTheRightActionTokenAreRefused(): void
    {
        foreach (['', '&T=', '&T=' . str_repeat('0', 57)] as $token) {
            foreach ([
                'edit-tag' => $this->longIds('old') . '&a=' . self::READ,
                'mark-all-as-read' => 's=' . self::READING_LIST,
            ] as $endpoint => $form) {
                $this->post($endpoint, $form . $token);
                self::assertResponseStatusCodeSame(401);
                self::assertSame('Unauthorized', $this->client->getResponse()->getContent());
                self::assertResponseHeaderSame('X-Reader-Google-Bad-Token', 'true');
            }
        }

        self::assertFalse($this->isRead('old'));
    }

    public function testWriteCallsArePostOnly(): void
    {
        foreach (['edit-tag?i=1&a=' . self::READ, 'mark-all-as-read?s=' . self::READING_LIST] as $path) {
            $this->client->request('GET', self::API . $path . '&T=' . rawurlencode($this->actionToken()), server: $this->auth());
            self::assertResponseStatusCodeSame(405);
        }
    }

    public function testSubscriptionsAndFoldersCannotBeChanged(): void
    {
        foreach (['subscription/edit', 'subscription/quickadd', 'rename-tag', 'disable-tag'] as $endpoint) {
            $this->post($endpoint, 'ac=subscribe&s=feed/https://example.com/x.xml&T=' . $this->actionToken());
            self::assertResponseStatusCodeSame(400);
            self::assertSame(UnsupportedWriteController::MESSAGE, $this->client->getResponse()->getContent());
            self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        }
    }

    private function actionToken(): string
    {
        $this->client->request('GET', self::API . 'token', server: $this->auth());
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    private function editTag(string $form, string $query = ''): void
    {
        $this->post('edit-tag' . $query, $form);
        self::assertResponseIsSuccessful();
        self::assertSame('OK', $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function post(string $path, string $form): void
    {
        $this->client->request('POST', self::API . $path, server: [
            ...$this->auth(),
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: $form);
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
     * @return list<string> the decimal ids of the stream among this test's articles, in the order of $this->ids()
     */
    private function own(string $path): array
    {
        $this->client->request('GET', self::API . $path, server: $this->auth());
        self::assertResponseIsSuccessful();
        /** @var array{itemRefs: list<array{id: string}>} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        $ids = array_column($answer['itemRefs'], 'id');

        return array_values(array_filter($this->ids(...array_keys($this->articles)), static fn (string $id): bool => \in_array($id, $ids, true)));
    }

    /**
     * @return list<string>
     */
    private function ids(string ...$titles): array
    {
        return array_values(array_map(fn (string $title): string => (string) $this->id($title), $titles));
    }

    private function longIds(string ...$titles): string
    {
        return implode('&', array_map(fn (string $title): string => \sprintf('i=tag:google.com,2005:reader/item/%016x', $this->id($title)), $titles));
    }

    private function decimalIds(string ...$titles): string
    {
        return 'i=' . implode('&i=', $this->ids(...$titles));
    }

    private function id(string $title): int
    {
        return (int) $this->articles[$title]->getId();
    }

    private function isRead(string $title): bool
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT 1 FROM user_article_read WHERE user_id = ? AND article_id = ?',
            [$this->user->getId(), $this->id($title)],
        ) !== false;
    }
}
