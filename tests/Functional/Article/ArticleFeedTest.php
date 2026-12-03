<?php

declare(strict_types=1);

namespace App\Tests\Functional\Article;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\Tests\Support\AtomSchema;
use App\User\Entity\ApiToken;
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
 * The outgoing feeds read with an API token only (firewall `feeds`): Atom and JSON, articles and bookmarks.
 */
#[CoversNothing]
final class ArticleFeedTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private User $user;

    private string $token;

    private Category $category;

    private Source $source;

    private Article $article;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $users->findFirst();
        if (! $user instanceof User) {
            $user = new User('feeds@example.com', 'hashed');
            $users->save($user, flush: true);
        }

        // access_control requires ROLE_ADMIN; a user created by another test may lack it
        $user->setRoles(['ROLE_ADMIN']);
        $users->save($user, flush: true);

        $this->user = $user;
        $issued = ApiToken::issue($user, 'Atom test', new \DateTimeImmutable());
        self::getContainer()->get(ApiTokenRepositoryInterface::class)->save($issued->apiToken, flush: true);
        $this->token = $issued->token;

        $this->category = new Category('Atom Feed', 'atom-feed', 98, '#22C55E');
        $this->source = new Source('Atom Feed Source', 'https://example.com/atom-feed.xml', $this->category, new \DateTimeImmutable());
        $this->article = new Article('Atom & feed <article>', 'https://example.com/atom-feed/1', $this->source, new \DateTimeImmutable('+1 hour'));
        $this->article->setCategory($this->category);
        $this->article->setSummary('What the feed reader shows.');
        $this->article->setKeywords(['Atom', 'RFC 4287']);
        $this->article->setScore(0.5);
        foreach ([$this->category, $this->source, $this->article] as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();
        self::getContainer()->get(UserArticleBookmarkRepositoryInterface::class)
            ->save(new UserArticleBookmark($user, $this->article, new \DateTimeImmutable()), flush: true);
    }

    protected function tearDown(): void
    {
        $bookmarks = self::getContainer()->get(UserArticleBookmarkRepositoryInterface::class);
        $bookmark = $bookmarks->findByUserAndArticle($this->user, $this->article);
        if ($bookmark instanceof UserArticleBookmark) {
            $bookmarks->remove($bookmark, flush: true);
        }

        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        $apiToken = $tokens->findOneByToken($this->token);
        if ($apiToken instanceof ApiToken) {
            $tokens->remove($apiToken, flush: true);
        }

        $this->em->clear();
        foreach ([
            Article::class => $this->article->getId(),
            Source::class => $this->source->getId(),
            Category::class => $this->category->getId(),
        ] as $class => $id) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id = :id')->setParameter('id', $id)->execute();
        }

        parent::tearDown();
    }

    public function testTheCategoryAtomFeedIsValidAndCarriesTheArticle(): void
    {
        $this->client->request('GET', '/feeds/articles.atom?category=atom-feed&access_token=' . $this->token);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/atom+xml; charset=UTF-8');
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertSame([], AtomSchema::violations($xml));

        $xpath = $this->xpath($xml);
        self::assertSame('News Aggregator: Atom Feed', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('http://localhost/feeds/articles.atom?category=atom-feed', $this->value($xpath, '/a:feed/a:link[@rel="self"]/@href'));
        self::assertSame('http://localhost/?category=atom-feed', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertSame(['Atom & feed <article>'], $this->values($xpath, '//a:entry/a:title'));
        self::assertSame('tag:localhost,2026:article/' . (int) $this->article->getId(), $this->value($xpath, '//a:entry/a:id'));
        self::assertSame('What the feed reader shows.', $this->value($xpath, '//a:entry/a:summary'));
        self::assertSame(['atom-feed', 'Atom', 'RFC 4287'], $this->values($xpath, '//a:entry/a:category/@term'));
        self::assertStringNotContainsString($this->token, $xml);
    }

    public function testTheBookmarkFeedsCarryTheBookmarkWithABearerToken(): void
    {
        $this->client->request('GET', '/feeds/bookmarks.atom', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token,
        ]);

        self::assertResponseIsSuccessful();
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertSame([], AtomSchema::violations($xml));
        $xpath = $this->xpath($xml);
        self::assertSame('News Aggregator: Bookmarks', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('http://localhost/?bookmarkedOnly=1', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertContains('Atom & feed <article>', $this->values($xpath, '//a:entry/a:title'));

        $this->client->request('GET', '/feeds/bookmarks.json?access_token=' . $this->token);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/feed+json');
        /** @var array{title: string, feed_url: string, items: list<array{id: string}>} $feed */
        $feed = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('News Aggregator: Bookmarks', $feed['title']);
        self::assertSame('http://localhost/feeds/bookmarks.json', $feed['feed_url']);
        self::assertContains((string) $this->article->getId(), array_column($feed['items'], 'id'));
    }

    public function testAtomErrorsArePlainText(): void
    {
        $this->client->request('GET', '/feeds/articles.atom');
        // access_control denies the request before the controller runs
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/feeds/bookmarks.atom');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/feeds/articles.atom?category=no-such-category&access_token=' . $this->token);
        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertSame('Unknown category "no-such-category".', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/feeds/bookmarks.json');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/feeds/articles.rss?access_token=' . $this->token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSubscribeOnTheDashboardIssuesATokenForTheCategoryFeed(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/?category=atom-feed');
        self::assertResponseIsSuccessful();
        $button = $crawler->filter('[data-subscribe] [data-subscribe-create]');
        self::assertSelectorTextContains('[data-subscribe]', 'Read category "atom-feed" in a feed reader');
        /** @var array{feed: string, category: string} $values */
        $values = json_decode((string) $button->attr('hx-vals'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'feed' => 'articles',
            'category' => 'atom-feed',
        ], $values);
        /** @var array{'X-CSRF-Token': string} $headers */
        $headers = json_decode((string) $button->attr('hx-headers'), true, flags: \JSON_THROW_ON_ERROR);

        $crawler = $this->client->request('POST', (string) $button->attr('hx-post'), $values, server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => $headers['X-CSRF-Token'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-subscribe-issued]', 'Token "Feed: Atom Feed" created');
        $atomUrl = (string) $crawler->filter('#subscribe-atom-url')->attr('value');
        self::assertStringStartsWith('http://localhost/feeds/articles.atom?category=atom-feed&access_token=na_', $atomUrl);
        self::assertStringStartsWith('http://localhost/feeds/articles.json?category=atom-feed&access_token=na_', (string) $crawler->filter('#subscribe-json-url')->attr('value'));

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $atomUrl);
        self::assertResponseIsSuccessful();
        self::assertSame(['Atom & feed <article>'], $this->values($this->xpath((string) $this->client->getResponse()->getContent()), '//a:entry/a:title'));

        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        parse_str((string) parse_url($atomUrl, \PHP_URL_QUERY), $query);
        $issued = $tokens->findOneByToken(\is_string($query['access_token'] ?? null) ? $query['access_token'] : '');
        self::assertInstanceOf(ApiToken::class, $issued);
        $tokens->remove($issued, flush: true);
    }

    public function testTheBookmarkViewSubscribesToTheBookmarks(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/?bookmarkedOnly=1&category=atom-feed');

        self::assertSelectorTextContains('[data-subscribe]', 'Read your bookmarks');
        self::assertSame('{"feed":"bookmarks","category":""}', $crawler->filter('[data-subscribe-create]')->attr('hx-vals'));
    }

    private function xpath(string $xml): \DOMXPath
    {
        self::assertNotSame('', $xml);
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($xml));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('a', 'http://www.w3.org/2005/Atom');

        return $xpath;
    }

    private function value(\DOMXPath $xpath, string $query): ?string
    {
        return $this->values($xpath, $query)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function values(\DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        self::assertInstanceOf(\DOMNodeList::class, $nodes);
        $values = [];
        foreach ($nodes as $node) {
            $values[] = $node->nodeValue ?? '';
        }

        return $values;
    }
}
