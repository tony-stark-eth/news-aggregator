<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\MessageHandler;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryClustererInterface;
use App\Article\Entity\Article;
use App\Article\Event\ArticleCreated;
use App\Article\Message\EnrichArticleMessage;
use App\Article\Message\FetchFullTextMessage;
use App\Article\MessageHandler\FetchSourceHandler;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Service\DeduplicationServiceInterface;
use App\Article\Service\SourceDuplicates;
use App\Article\ValueObject\ArticleFingerprint;
use App\Article\ValueObject\EnrichmentStatus;
use App\Article\ValueObject\FetchResult;
use App\Article\ValueObject\FullTextStatus;
use App\Article\ValueObject\PersistItemResult;
use App\Article\ValueObject\Url;
use App\Enrichment\Service\RuleBasedEnrichmentServiceInterface;
use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ApiKeyAiAvailability;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\Source\Exception\FeedFetchException;
use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\FeedFetcherServiceInterface;
use App\Source\Service\FeedItem;
use App\Source\Service\FeedItemCollection;
use App\Source\Service\FeedParserServiceInterface;
use App\Source\ValueObject\SourceHealth;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[CoversClass(FetchSourceHandler::class)]
#[UsesClass(FetchSourceMessage::class)]
#[UsesClass(FeedItem::class)]
#[UsesClass(FeedItemCollection::class)]
#[UsesClass(FetchResult::class)]
#[UsesClass(PersistItemResult::class)]
#[UsesClass(ArticleFingerprint::class)]
#[UsesClass(ArticleCreated::class)]
#[UsesClass(FeedFetchException::class)]
#[UsesClass(EnrichArticleMessage::class)]
#[UsesClass(ApiKeyAiAvailability::class)]
#[UsesClass(FetchFullTextMessage::class)]
#[UsesClass(EnrichmentStatus::class)]
#[UsesClass(FullTextStatus::class)]
#[UsesClass(Url::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryCandidateSet::class)]
#[UsesClass(SourceDuplicates::class)]
final class FetchSourceHandlerTest extends TestCase
{
    private MockClock $clock;

    private Source $source;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-04-04 12:00:00');
        $this->source = $this->createSource();
    }

    public function testHandlesFetchAndPersistsArticles(): void
    {
        // Put source into degraded state so recordSuccess() is observable
        $this->source->recordFailure('previous error', new \DateTimeImmutable('2026-04-04 12:00:00'));
        self::assertSame(SourceHealth::Degraded, $this->source->getHealthStatus());

        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $enrichment = $this->createMock(RuleBasedEnrichmentServiceInterface::class);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            // Titles far apart: the same source's similar titles count as one item
            new FeedItem('Parliament passes the budget', 'https://example.com/1', '<p>Content</p>', 'Content text here for summarization', null),
            new FeedItem('Chess final ends in a draw', 'https://example.com/2', null, null, null),
        ]));

        $enrichment->expects(self::exactly(2))->method('enrich');

        $saved = [];
        $articleRepository->expects(self::exactly(2))
            ->method('save')
            ->willReturnCallback(function (Article $article, bool $flush) use (&$saved): void {
                self::assertTrue($flush, 'save() must be called with flush: true');
                $saved[] = $article;
            });

        $articleRepository->expects(self::once())->method('flush');

        $eventDispatcher->expects(self::exactly(2))
            ->method('dispatch')
            ->with(self::callback(static fn (mixed $event): bool => $event instanceof ArticleCreated));

        $logger->expects(self::once())
            ->method('info')
            ->with(
                self::stringContains('new articles'),
                self::callback(static fn (array $context): bool => $context['source'] === 'Test'
                    && $context['count'] === 2
                    && $context['total'] === 2),
            );

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            enrichment: $enrichment,
            eventDispatcher: $eventDispatcher,
            logger: $logger,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(2, $saved);
        self::assertSame('Parliament passes the budget', $saved[0]->getTitle());
        self::assertSame('<p>Content</p>', $saved[0]->getContentRaw());
        self::assertSame('Content text here for summarization', $saved[0]->getContentText());
        self::assertNotNull($saved[0]->getFingerprint());
        self::assertNull($saved[1]->getContentRaw());
        self::assertNull($saved[1]->getFingerprint());
        self::assertSame(EnrichmentStatus::Pending, $saved[0]->getEnrichmentStatus());
        self::assertSame(EnrichmentStatus::Pending, $saved[1]->getEnrichmentStatus());
        self::assertSame(SourceHealth::Healthy, $this->source->getHealthStatus());
        self::assertSame(0, $this->source->getErrorCount());
    }

    public function testRecordsFailureOnFetchError(): void
    {
        $sourceRepository = $this->createMock(SourceRepositoryInterface::class);
        $sourceRepository->method('findById')->willReturn($this->source);
        $logger = $this->createMock(LoggerInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willThrowException(
            FeedFetchException::fromUrl('https://example.com/feed', 'timeout'),
        );

        $sourceRepository->expects(self::once())->method('flush');

        $logger->expects(self::once())
            ->method('warning')
            ->with(
                self::stringContains('fetch failed'),
                self::callback(static fn (array $context): bool => $context['source'] === 'Test'
                    && \is_string($context['error'])
                    && $context['error'] !== ''),
            );

        $handler = $this->createHandler(
            sourceRepository: $sourceRepository,
            fetcher: $fetcher,
            logger: $logger,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertSame(SourceHealth::Degraded, $this->source->getHealthStatus());
        self::assertSame(1, $this->source->getErrorCount());
    }

    public function testSkipsDisabledSource(): void
    {
        $fetcher = $this->createMock(FeedFetcherServiceInterface::class);
        $fetcher->expects(self::never())->method('fetch');

        $this->source->setEnabled(false);

        $handler = $this->createHandler(fetcher: $fetcher);

        ($handler)(new FetchSourceMessage(1));

        self::assertFalse($this->source->isEnabled());
    }

    public function testSkipsDuplicateArticles(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $enrichment = $this->createMock(RuleBasedEnrichmentServiceInterface::class);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('Duplicate', 'https://example.com/dup', null, null, null),
            new FeedItem('Unique', 'https://example.com/new', null, null, null),
        ]));

        $dedup = $this->createStub(DeduplicationServiceInterface::class);
        $dedup->method('forSource')->willReturn(new SourceDuplicates(['https://example.com/dup']));

        $articleRepository->expects(self::once())->method('save');
        $enrichment->expects(self::once())->method('enrich');
        $articleRepository->expects(self::once())->method('flush');

        $eventDispatcher->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static fn (mixed $event): bool => $event instanceof ArticleCreated));

        $logger->expects(self::once())
            ->method('info')
            ->with(
                self::stringContains('new articles'),
                self::callback(static fn (array $context): bool => $context['count'] === 1 && $context['total'] === 2),
            );

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            dedup: $dedup,
            enrichment: $enrichment,
            eventDispatcher: $eventDispatcher,
            logger: $logger,
        );

        ($handler)(new FetchSourceMessage(1));
    }

    public function testDispatchesArticleCreatedEventsForEachNewArticle(): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('First', 'https://example.com/1', null, null, null),
            new FeedItem('Second', 'https://example.com/2', null, null, null),
            new FeedItem('Third', 'https://example.com/3', null, null, null),
        ]));

        $dispatched = [];
        $eventDispatcher->expects(self::exactly(3))
            ->method('dispatch')
            ->willReturnCallback(function (ArticleCreated $event) use (&$dispatched): ArticleCreated {
                $dispatched[] = $event->article->getTitle();

                return $event;
            });

        $handler = $this->createHandler(
            fetcher: $fetcher,
            parser: $parser,
            eventDispatcher: $eventDispatcher,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertSame(['First', 'Second', 'Third'], $dispatched);
    }

    public function testDispatchesFetchFullTextMessageWhenFullTextEnabled(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $messageBus = $this->createMock(MessageBusInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('First', 'https://example.com/1', null, null, null),
            new FeedItem('Second', 'https://example.com/2', null, null, null),
        ]));

        $nextId = 1;
        $articleRepository->method('save')
            ->willReturnCallback(function (Article $article) use (&$nextId): void {
                $ref = new \ReflectionProperty(Article::class, 'id');
                $ref->setValue($article, $nextId++);
            });
        $articleRepository->method('flush');

        $dispatched = [];
        $messageBus->expects(self::exactly(2))
            ->method('dispatch')
            ->with(self::callback(static function (mixed $message) use (&$dispatched): bool {
                self::assertInstanceOf(FetchFullTextMessage::class, $message);
                $dispatched[] = $message;

                return true;
            }))
            ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            messageBus: $messageBus,
            fullTextEnabled: true,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(2, $dispatched);
        self::assertSame(1, $dispatched[0]->articleId);
        self::assertSame(2, $dispatched[1]->articleId);
    }

    public function testDispatchesEnrichArticleMessageWhenFullTextDisabled(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $messageBus = $this->createMock(MessageBusInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('First', 'https://example.com/1', null, null, null),
        ]));

        $nextId = 1;
        $articleRepository->method('save')
            ->willReturnCallback(function (Article $article) use (&$nextId): void {
                $ref = new \ReflectionProperty(Article::class, 'id');
                $ref->setValue($article, $nextId++);
            });
        $articleRepository->method('flush');

        $dispatched = [];
        $messageBus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static function (mixed $message) use (&$dispatched): bool {
                self::assertInstanceOf(EnrichArticleMessage::class, $message);
                $dispatched[] = $message;

                return true;
            }))
            ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            messageBus: $messageBus,
            fullTextEnabled: false,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(1, $dispatched);
        self::assertSame(1, $dispatched[0]->articleId);
    }

    public function testCompletesEnrichmentWithoutQueueWhenNeitherFullTextNorAiIsAvailable(): void
    {
        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('First', 'https://example.com/1', null, null, null),
        ]));

        $saved = [];
        $articleRepository = $this->createStub(ArticleRepositoryInterface::class);
        $articleRepository->method('isConnectionHealthy')->willReturn(true);
        $articleRepository->method('save')
            ->willReturnCallback(static function (Article $article) use (&$saved): void {
                new \ReflectionProperty(Article::class, 'id')->setValue($article, 1);
                $saved[] = $article;
            });

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            messageBus: $messageBus,
            fullTextEnabled: false,
            apiKey: '',
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(1, $saved);
        self::assertSame(EnrichmentStatus::Complete, $saved[0]->getEnrichmentStatus());
        self::assertEquals($this->clock->now(), $saved[0]->getEnrichedAt());
    }

    public function testQueuesFullTextWithoutAiWhenFullTextIsEnabled(): void
    {
        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('First', 'https://example.com/1', null, null, null),
        ]));

        $saved = [];
        $articleRepository = $this->createStub(ArticleRepositoryInterface::class);
        $articleRepository->method('isConnectionHealthy')->willReturn(true);
        $articleRepository->method('save')
            ->willReturnCallback(static function (Article $article) use (&$saved): void {
                new \ReflectionProperty(Article::class, 'id')->setValue($article, 1);
                $saved[] = $article;
            });

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::once())->method('dispatch')
            ->with(self::isInstanceOf(FetchFullTextMessage::class))
            ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            messageBus: $messageBus,
            fullTextEnabled: true,
            apiKey: '',
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertSame(EnrichmentStatus::Pending, $saved[0]->getEnrichmentStatus());
    }

    public function testSetsFullTextStatusPendingWhenFullTextEnabled(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('Article', 'https://example.com/1', null, null, null),
        ]));

        $saved = [];
        $articleRepository->expects(self::once())
            ->method('save')
            ->willReturnCallback(function (Article $article) use (&$saved): void {
                $ref = new \ReflectionProperty(Article::class, 'id');
                $ref->setValue($article, 1);
                $saved[] = $article;
            });

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            fullTextEnabled: true,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(1, $saved);
        self::assertSame(FullTextStatus::Pending, $saved[0]->getFullTextStatus());
    }

    public function testSetsArticlePropertiesFromFeedItem(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $publishedAt = new \DateTimeImmutable('2026-04-01 10:00:00');

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('Title', 'https://example.com/1', '<p>Raw</p>', 'Plain text', $publishedAt),
        ]));

        $saved = [];
        $articleRepository->expects(self::once())
            ->method('save')
            ->willReturnCallback(function (Article $article) use (&$saved): void {
                $saved[] = $article;
            });

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(1, $saved);
        $article = $saved[0];
        self::assertSame('<p>Raw</p>', $article->getContentRaw());
        self::assertSame('Plain text', $article->getContentText());
        self::assertSame($publishedAt, $article->getPublishedAt());
        self::assertNotNull($article->getFingerprint());
    }

    public function testStripsTrackingParamsFromArticleUrl(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem(
                'Tracked Article',
                'https://example.com/article?utm_source=rss&utm_medium=feed&id=42',
                null,
                null,
                null,
            ),
        ]));

        $saved = [];
        $articleRepository->expects(self::once())
            ->method('save')
            ->willReturnCallback(function (Article $article) use (&$saved): void {
                $saved[] = $article;
            });

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
        );

        ($handler)(new FetchSourceMessage(1));

        self::assertCount(1, $saved);
        self::assertSame('https://example.com/article?id=42', $saved[0]->getUrl());
    }

    public function testDeduplicationUsesSanitizedUrl(): void
    {
        $dedup = $this->createMock(DeduplicationServiceInterface::class);

        $fetcher = $this->createStub(FeedFetcherServiceInterface::class);
        $fetcher->method('fetch')->willReturn('<rss>...</rss>');

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem(
                'Article',
                'https://example.com/article?utm_source=twitter&fbclid=abc123',
                null,
                null,
                null,
            ),
            new FeedItem('Article', 'https://example.com/second?utm_medium=rss', null, null, null),
        ]));

        $dedup->expects(self::once())
            ->method('forSource')
            ->with(1, ['https://example.com/article', 'https://example.com/second'])
            ->willReturn(new SourceDuplicates(['https://example.com/article', 'https://example.com/second']));
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepository->expects(self::never())->method('save');

        $handler = $this->createHandler(
            articleRepository: $articleRepository,
            fetcher: $fetcher,
            parser: $parser,
            dedup: $dedup,
        );

        ($handler)(new FetchSourceMessage(1));
    }

    public function testAnItemTheFeedListsTwiceIsStoredOnce(): void
    {
        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection([
            new FeedItem('Same story', 'https://example.com/a', null, null, null),
            new FeedItem('Same story', 'https://example.com/a?utm_source=rss', null, null, null),
        ]));
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepository->method('isConnectionHealthy')->willReturn(true);
        $articleRepository->expects(self::once())->method('save');

        $handler = $this->createHandler(articleRepository: $articleRepository, parser: $parser);
        ($handler)(new FetchSourceMessage(1));
    }

    public function testAnArticleThatJoinedAStoryIsAnnouncedAsStoryMember(): void
    {
        $clusterer = $this->createStub(StoryClustererInterface::class);
        $clusterer->method('recentCandidates')->willReturn(new StoryCandidateSet());
        $clusterer->method('cluster')->willReturnCallback(
            static fn (StoryArticle $article): ?int => $article->title === 'Chess final ends in a draw' ? 5 : null,
        );
        $joined = [];
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(self::exactly(2))->method('dispatch')
            ->willReturnCallback(static function (ArticleCreated $event) use (&$joined): ArticleCreated {
                $joined[$event->article->getTitle()] = $event->joinedStory;

                return $event;
            });

        $handler = $this->createHandler(
            articleRepository: $this->repositoryAssigningIds(),
            parser: $this->parserOf('Parliament passes the budget', 'Chess final ends in a draw'),
            eventDispatcher: $eventDispatcher,
            clusterer: $clusterer,
        );
        ($handler)(new FetchSourceMessage(1));

        self::assertSame([
            'Parliament passes the budget' => false,
            'Chess final ends in a draw' => true,
        ], $joined);
    }

    public function testClustersEachStoredArticleBeforeArticleCreated(): void
    {
        $order = [];
        $candidates = new StoryCandidateSet();
        $clusterer = $this->createMock(StoryClustererInterface::class);
        $clusterer->expects(self::once())->method('recentCandidates')->willReturn($candidates);
        $clusterer->expects(self::exactly(2))
            ->method('cluster')
            ->willReturnCallback(static function (StoryArticle $article, StoryCandidateSet $set) use (&$order, $candidates): ?int {
                self::assertSame($candidates, $set);
                $order[] = 'cluster ' . $article->title;

                return null;
            });
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(self::exactly(2))->method('dispatch')
            ->willReturnCallback(static function (object $event) use (&$order): object {
                self::assertInstanceOf(ArticleCreated::class, $event);
                $order[] = 'created ' . $event->article->getTitle();

                return $event;
            });

        $handler = $this->createHandler(
            articleRepository: $this->repositoryAssigningIds(),
            parser: $this->parserOf('Parliament passes the budget', 'Chess final ends in a draw'),
            eventDispatcher: $eventDispatcher,
            clusterer: $clusterer,
        );
        ($handler)(new FetchSourceMessage(1));

        self::assertSame(['cluster Parliament passes the budget', 'cluster Chess final ends in a draw', 'created Parliament passes the budget', 'created Chess final ends in a draw'], $order);
    }

    public function testFailedClusteringIsLoggedAndKeepsTheArticle(): void
    {
        $clusterer = $this->createStub(StoryClustererInterface::class);
        $clusterer->method('recentCandidates')->willReturn(new StoryCandidateSet());
        $clusterer->method('cluster')->willThrowException(new \RuntimeException('database gone'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::stringContains('Story clustering failed'),
            self::callback(static fn (array $context): bool => $context['id'] === 7 && $context['error'] === 'database gone'),
        );
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(self::once())->method('dispatch')
            ->with(self::callback(static fn (ArticleCreated $event): bool => ! $event->joinedStory));

        $handler = $this->createHandler(
            articleRepository: $this->repositoryAssigningIds(),
            parser: $this->parserOf('Parliament passes the budget'),
            eventDispatcher: $eventDispatcher,
            logger: $logger,
            clusterer: $clusterer,
        );
        ($handler)(new FetchSourceMessage(1));
    }

    private function repositoryAssigningIds(): ArticleRepositoryInterface
    {
        $nextId = 7;
        $repository = $this->createStub(ArticleRepositoryInterface::class);
        $repository->method('isConnectionHealthy')->willReturn(true);
        $repository->method('save')->willReturnCallback(static function (Article $article) use (&$nextId): void {
            new \ReflectionProperty(Article::class, 'id')->setValue($article, $nextId++);
        });

        return $repository;
    }

    private function parserOf(string ...$titles): FeedParserServiceInterface
    {
        $items = [];
        foreach ($titles as $i => $title) {
            $items[] = new FeedItem($title, 'https://example.com/story-' . $i, null, null, null);
        }

        $parser = $this->createStub(FeedParserServiceInterface::class);
        $parser->method('parse')->willReturn(new FeedItemCollection($items));

        return $parser;
    }

    private function createSource(): Source
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');

        return new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
    }

    private function createHandler(
        ?ArticleRepositoryInterface $articleRepository = null,
        ?SourceRepositoryInterface $sourceRepository = null,
        ?FeedFetcherServiceInterface $fetcher = null,
        ?FeedParserServiceInterface $parser = null,
        ?DeduplicationServiceInterface $dedup = null,
        ?RuleBasedEnrichmentServiceInterface $enrichment = null,
        ?EventDispatcherInterface $eventDispatcher = null,
        ?MessageBusInterface $messageBus = null,
        ?LoggerInterface $logger = null,
        bool $fullTextEnabled = true,
        string $apiKey = 'sk-test',
        ?StoryClustererInterface $clusterer = null,
    ): FetchSourceHandler {
        if (! $clusterer instanceof StoryClustererInterface) {
            $clusterer = $this->createStub(StoryClustererInterface::class);
            $clusterer->method('recentCandidates')->willReturn(new StoryCandidateSet());
        }

        if (! $sourceRepository instanceof SourceRepositoryInterface) {
            $sourceRepository = $this->createStub(SourceRepositoryInterface::class);
            $sourceRepository->method('findById')->willReturn($this->source);
        }

        if (! $dedup instanceof DeduplicationServiceInterface) {
            $dedup = $this->createStub(DeduplicationServiceInterface::class);
            $dedup->method('forSource')->willReturn(new SourceDuplicates([]));
        }

        if (! $messageBus instanceof MessageBusInterface) {
            $messageBus = $this->createStub(MessageBusInterface::class);
            $messageBus->method('dispatch')->willReturnCallback(
                static fn (object $message): Envelope => new Envelope($message),
            );
        }

        if (! $articleRepository instanceof ArticleRepositoryInterface) {
            $articleRepository = $this->createStub(ArticleRepositoryInterface::class);
            $articleRepository->method('isConnectionHealthy')->willReturn(true);
        }

        return new FetchSourceHandler(
            $articleRepository,
            $sourceRepository,
            $fetcher ?? $this->createStub(FeedFetcherServiceInterface::class),
            $parser ?? $this->createStub(FeedParserServiceInterface::class),
            $dedup,
            $enrichment ?? $this->createStub(RuleBasedEnrichmentServiceInterface::class),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
            $messageBus,
            $this->clock,
            $logger ?? new NullLogger(),
            new ApiKeyAiAvailability(new AiEndpoint(openRouterApiKey: $apiKey)),
            $clusterer,
            $fullTextEnabled,
        );
    }
}
