<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Cluster;

use App\Article\Cluster\StoryClustererInterface;
use App\Article\Entity\StoryCluster;
use App\Article\Event\ArticleCreated;
use App\Article\MessageHandler\FetchSourceHandler;
use App\Article\Repository\ArticleRepository;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepository;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Article\Service\DeduplicationService;
use App\Article\Service\DeduplicationServiceInterface;
use App\Article\Service\SourceDuplicates;
use App\Enrichment\Service\RuleBasedEnrichmentServiceInterface;
use App\Notification\Entity\AlertRule;
use App\Notification\Message\SendNotificationMessage;
use App\Notification\MessageHandler\SendNotificationHandler;
use App\Notification\Repository\NotificationLogRepository;
use App\Notification\Service\NotificationDispatchService;
use App\Notification\ValueObject\AlertRuleType;
use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\FeedFetcherServiceInterface;
use App\Source\Service\FeedParserServiceInterface;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Package 15 step 2: an item another source already delivered is stored and joins the story; a repost by the same
 * source is still dropped, and one story raises one alert.
 */
#[CoversClass(FetchSourceHandler::class)]
#[CoversClass(DeduplicationService::class)]
#[CoversClass(SourceDuplicates::class)]
#[CoversClass(ArticleRepository::class)]
#[CoversClass(StoryClusterRepository::class)]
#[CoversClass(NotificationLogRepository::class)]
#[CoversClass(NotificationDispatchService::class)]
#[CoversClass(SendNotificationHandler::class)]
final class KeepDuplicatesTest extends KernelTestCase
{
    private const string TITLE = 'Warren Buffett dies at 96, Berkshire Hathaway says';

    private const string TEXT = 'Warren Buffett, the investor who built Berkshire Hathaway into a conglomerate, has died at the age of 96, the company said on Saturday.';

    private EntityManagerInterface $em;

    private \DateTimeImmutable $now;

    /**
     * @var array<string, string> feed URL => RSS
     */
    private array $feeds = [];

    /**
     * @var list<ArticleCreated>
     */
    private array $events = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->now = self::getContainer()->get(ClockInterface::class)->now();
        $this->em->getConnection()->beginTransaction();
        $this->em->getConnection()->executeStatement('DELETE FROM notification_log');
        $this->em->getConnection()->executeStatement('DELETE FROM article');
        $this->em->getConnection()->executeStatement('DELETE FROM story_cluster');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheSameItemFromTwoSourcesGivesTwoArticlesInOneStory(): void
    {
        [$wire, $paper] = $this->sources('Wire', 'Paper');
        $this->feeds[$wire->getFeedUrl()] = $this->rss([[self::TITLE, 'https://wire.example/buffett', self::TEXT]]);
        $this->feeds[$paper->getFeedUrl()] = $this->rss([
            [self::TITLE, 'https://paper.example/2026/buffett', self::TEXT],
            ['Chess world championship ends in a draw', 'https://paper.example/chess', 'The final game was drawn.'],
        ]);

        $this->fetch($wire);
        $this->fetch($paper);

        $buffett = $this->articlesTitled(self::TITLE);
        self::assertCount(2, $buffett);
        self::assertNotNull($buffett[0]['cluster_id']);
        self::assertSame($buffett[0]['cluster_id'], $buffett[1]['cluster_id']);
        self::assertNull($this->articlesTitled('Chess world championship ends in a draw')[0]['cluster_id']);
        self::assertSame(['created', 'story', 'created'], array_map(
            static fn (ArticleCreated $event): string => $event->joinedStory ? 'story' : 'created',
            $this->events,
        ));

        // What the Mercure subscriber reads for the "story-updated" event
        $stories = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $story = $stories->findByArticle($buffett[1]['id']);
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame($buffett[0]['cluster_id'], $story->getId());
        self::assertSame(2, $story->getSourceCount());
        self::assertSame([$buffett[0]['id'], $buffett[1]['id']], $stories->findMemberIds($buffett[0]['cluster_id']));
        self::assertNull($stories->findByArticle($this->articlesTitled('Chess world championship ends in a draw')[0]['id']));
    }

    public function testARepostByTheSameSourceIsStillDropped(): void
    {
        [$wire] = $this->sources('Wire');
        $this->feeds[$wire->getFeedUrl()] = $this->rss([[self::TITLE, 'https://wire.example/buffett', self::TEXT]]);
        $this->fetch($wire);

        // New URL, the same title with another ending, other text
        $this->feeds[$wire->getFeedUrl()] = $this->rss([[self::TITLE . '!', 'https://wire.example/buffett-update', 'Updated text.']]);
        $this->fetch($wire);

        self::assertCount(1, $this->articlesTitled(self::TITLE));
        self::assertSame([], $this->articlesTitled(self::TITLE . '!'));
    }

    public function testAStoryRaisesOneAlert(): void
    {
        [$wire, $paper, $radio] = $this->sources('Wire', 'Paper', 'Radio');
        $this->feeds[$wire->getFeedUrl()] = $this->rss([[self::TITLE, 'https://wire.example/buffett', self::TEXT]]);
        $this->feeds[$paper->getFeedUrl()] = $this->rss([[self::TITLE, 'https://paper.example/buffett', self::TEXT]]);
        $this->feeds[$radio->getFeedUrl()] = $this->rss([['Buffett memorial planned in Omaha', 'https://radio.example/omaha', 'A memorial is planned.']]);
        $this->fetch($wire);
        $this->fetch($paper);
        $this->fetch($radio);

        $user = new User('alerts-story@example.com', 'x');
        $rule = new AlertRule('Buffett', AlertRuleType::Keyword, $user, $this->now);
        $rule->setKeywords(['buffett']);
        $this->em->persist($user);
        $this->em->persist($rule);
        $this->em->flush();

        $handler = self::getContainer()->get(SendNotificationHandler::class);
        $ids = array_column([...$this->articlesTitled(self::TITLE), ...$this->articlesTitled('Buffett memorial planned in Omaha')], 'id');
        foreach ($ids as $id) {
            $handler(new SendNotificationMessage((int) $rule->getId(), $id, ['buffett']));
        }

        $alerted = $this->em->getConnection()->fetchFirstColumn(
            'SELECT article_id FROM notification_log WHERE alert_rule_id = ? ORDER BY id',
            [$rule->getId()],
        );
        // The first member of the story and the unrelated article; the second member is skipped
        self::assertSame([$ids[0], $ids[2]], $alerted);
    }

    /**
     * @return list<Source>
     */
    private function sources(string ...$names): array
    {
        $category = new Category('Keep World', 'keep-world', 10, '#3B82F6');
        $this->em->persist($category);
        $sources = [];
        foreach ($names as $name) {
            $source = new Source($name, 'https://' . strtolower($name) . '.example/feed.xml', $category, $this->now);
            $this->em->persist($source);
            $sources[] = $source;
        }

        $this->em->flush();

        return $sources;
    }

    private function fetch(Source $source): void
    {
        $container = self::getContainer();
        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturnCallback(fn (string $url): string => $this->feeds[$url]);
        $dispatcher = $this->createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (object $event): object {
            if ($event instanceof ArticleCreated) {
                $this->events[] = $event;
            }

            return $event;
        });
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $handler = new FetchSourceHandler(
            $container->get(ArticleRepositoryInterface::class),
            $container->get(SourceRepositoryInterface::class),
            $fetcher,
            $container->get(FeedParserServiceInterface::class),
            $container->get(DeduplicationServiceInterface::class),
            $container->get(RuleBasedEnrichmentServiceInterface::class),
            $dispatcher,
            $bus,
            $container->get(ClockInterface::class),
            new NullLogger(),
            $container->get(AiAvailabilityInterface::class),
            $container->get(StoryClustererInterface::class),
            false,
        );
        $handler(new FetchSourceMessage((int) $source->getId()));
    }

    /**
     * @param list<array{string, string, string}> $items title, link, text
     */
    private function rss(array $items): string
    {
        $xml = '';
        foreach ($items as [$title, $link, $text]) {
            $xml .= \sprintf(
                '<item><title>%s</title><link>%s</link><description>%s</description><pubDate>%s</pubDate></item>',
                htmlspecialchars($title),
                htmlspecialchars($link),
                htmlspecialchars($text),
                $this->now->modify('-1 hour')->format(\DATE_RSS),
            );
        }

        return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title>'
            . '<link>https://example.com</link><description>Feed</description>' . $xml . '</channel></rss>';
    }

    /**
     * @return list<array{id: int, cluster_id: int|null}>
     */
    private function articlesTitled(string $title): array
    {
        /** @var list<array{id: int, cluster_id: int|null}> */
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT id, cluster_id FROM article WHERE title = ? ORDER BY id',
            [$title],
        );
    }
}
