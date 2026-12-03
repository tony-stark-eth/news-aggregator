<?php

declare(strict_types=1);

namespace App\Tests\Functional\Notification;

use App\Article\Entity\Article;
use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Notification\Entity\AlertRule;
use App\Notification\Entity\NotificationLog;
use App\Notification\ValueObject\AlertRuleType;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\Tests\Support\AtomSchema;
use App\Tests\Support\AtomXPath;
use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * `/feeds/alerts.atom` and `/feeds/digests.atom` (package 11 step 4): the token user's alert matches and digests
 * only, and the Subscribe menus on the alert and digest pages.
 */
#[CoversNothing]
final class AlertDigestFeedTest extends WebTestCase
{
    use AtomXPath;

    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private User $user;

    private string $token;

    /**
     * Entities to delete after the test, in order: [class, id].
     *
     * @var list<array{class-string, mixed}>
     */
    private array $created = [];

    private NotificationLog $match;

    private DigestLog $digest;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $users->findFirst();
        if (! $user instanceof User) {
            $user = new User('alert-feeds@example.com', 'hashed');
        }

        // access_control requires ROLE_ADMIN; a user created by another test may lack it
        $user->setRoles(['ROLE_ADMIN']);
        $users->save($user, flush: true);
        $this->user = $user;

        $issued = ApiToken::issue($user, 'Alert feed test', new \DateTimeImmutable());
        self::getContainer()->get(ApiTokenRepositoryInterface::class)->save($issued->apiToken, flush: true);
        $this->token = $issued->token;

        $other = new User('alert-feeds-other@example.com', 'hashed');
        $category = new Category('Alert Feed', 'alert-feed', 97, '#22C55E');
        $source = new Source('Alert Feed Source', 'https://example.com/alert-feed.xml', $category, new \DateTimeImmutable());
        $article = new Article('Fab <halted> & more', 'https://example.com/alert-feed/1', $source, new \DateTimeImmutable());
        $article->setCategory($category);
        $article->setSummary('A fab stops.');

        $rule = new AlertRule('Feed rule', AlertRuleType::Keyword, $user, new \DateTimeImmutable());
        $otherRule = new AlertRule('Other rule', AlertRuleType::Keyword, $other, new \DateTimeImmutable());
        $this->match = new NotificationLog($rule, $article, 'keyword', true, new \DateTimeImmutable('+1 hour'));
        $otherMatch = new NotificationLog($otherRule, $article, 'keyword', true, new \DateTimeImmutable('+1 hour'));

        $config = new DigestConfig('Feed digest', '0 7 * * *', $user, new \DateTimeImmutable());
        $otherConfig = new DigestConfig('Other digest', '0 7 * * *', $other, new \DateTimeImmutable());
        $this->digest = new DigestLog($config, new \DateTimeImmutable('+1 hour'), 1, "## Chips\n\nA **fab** stops.", true);
        $otherDigest = new DigestLog($otherConfig, new \DateTimeImmutable('+1 hour'), 1, 'Not yours.', true);

        $entities = [$other, $category, $source, $article, $rule, $otherRule, $this->match, $otherMatch, $config, $otherConfig, $this->digest, $otherDigest];
        foreach ($entities as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();
        foreach (array_reverse($entities) as $entity) {
            $this->created[] = [$entity::class, $this->em->getClassMetadata($entity::class)->getIdentifierValues($entity)['id'] ?? null];
        }
    }

    protected function tearDown(): void
    {
        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        foreach ($tokens->findByUser($this->user) as $apiToken) {
            if (str_starts_with($apiToken->getName(), 'Feed: ') || $apiToken->getName() === 'Alert feed test') {
                $tokens->remove($apiToken, flush: true);
            }
        }

        $this->em->clear();
        foreach ($this->created as [$class, $id]) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id = :id')->setParameter('id', $id)->execute();
        }

        parent::tearDown();
    }

    public function testTheAlertFeedCarriesOnlyTheUsersMatches(): void
    {
        $this->client->request('GET', '/feeds/alerts.atom?access_token=' . $this->token);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/atom+xml; charset=UTF-8');
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertSame([], AtomSchema::violations($xml));
        $xpath = $this->xpath($xml);
        self::assertSame('News Aggregator: Alert matches', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('http://localhost/feeds/alerts.atom', $this->value($xpath, '/a:feed/a:link[@rel="self"]/@href'));
        self::assertSame('http://localhost/alerts', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertSame('Feed rule: Fab <halted> & more', $this->value($xpath, '//a:entry[1]/a:title'));
        self::assertSame('tag:localhost,2026:alert-match/' . (int) $this->match->getId(), $this->value($xpath, '//a:entry[1]/a:id'));
        self::assertSame('A fab stops.', $this->value($xpath, '//a:entry[1]/a:summary'));
        self::assertNotContains('Other rule', $this->values($xpath, '//a:entry/na:alert-rule'));
        self::assertStringNotContainsString($this->token, $xml);
    }

    public function testTheDigestFeedCarriesOnlyTheUsersDigestsWithALinkToEach(): void
    {
        $this->client->request('GET', '/feeds/digests.atom', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token,
        ]);

        self::assertResponseIsSuccessful();
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertSame([], AtomSchema::violations($xml));
        $xpath = $this->xpath($xml);
        self::assertSame('News Aggregator: Digests', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('http://localhost/digests', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertSame('tag:localhost,2026:digest/' . (int) $this->digest->getId(), $this->value($xpath, '//a:entry[1]/a:id'));
        self::assertSame('http://localhost/digests/log/' . (int) $this->digest->getId(), $this->value($xpath, '//a:entry[1]/a:link/@href'));
        self::assertStringContainsString('<strong>fab</strong>', (string) $this->value($xpath, '//a:entry[1]/a:content'));
        self::assertNotContains('Other digest', $this->values($xpath, '//a:entry/na:digest'));
    }

    public function testWithoutATokenBothFeedsAnswer401(): void
    {
        $this->client->request('GET', '/feeds/alerts.atom');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/feeds/digests.atom?access_token=na_' . str_repeat('0', 40));
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/feeds/alerts.json?access_token=' . $this->token);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function pages(): iterable
    {
        yield 'alerts' => ['/alerts', 'alerts', 'Feed: Alert matches', '/feeds/alerts.atom'];
        yield 'digests' => ['/digests', 'digests', 'Feed: Digests', '/feeds/digests.atom'];
    }

    #[DataProvider('pages')]
    public function testThePageSubscribesToItsAtomFeed(string $page, string $feed, string $name, string $path): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', $page);
        self::assertResponseIsSuccessful();
        $button = $crawler->filter('[data-subscribe] [data-subscribe-create]');
        /** @var array{feed: string} $values */
        $values = json_decode((string) $button->attr('hx-vals'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'feed' => $feed,
        ], $values);
        /** @var array{'X-CSRF-Token': string} $headers */
        $headers = json_decode((string) $button->attr('hx-headers'), true, flags: \JSON_THROW_ON_ERROR);

        $crawler = $this->client->request('POST', (string) $button->attr('hx-post'), $values, server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => $headers['X-CSRF-Token'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-subscribe-issued]', \sprintf('Token "%s" created', $name));
        self::assertCount(0, $crawler->filter('#subscribe-json-url'));
        $atomUrl = (string) $crawler->filter('#subscribe-atom-url')->attr('value');
        self::assertStringStartsWith('http://localhost' . $path . '?access_token=na_', $atomUrl);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $atomUrl);
        self::assertResponseIsSuccessful();
        self::assertSame([], AtomSchema::violations((string) $this->client->getResponse()->getContent()));
    }
}
