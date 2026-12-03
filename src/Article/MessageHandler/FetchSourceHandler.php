<?php

declare(strict_types=1);

namespace App\Article\MessageHandler;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryClustererInterface;
use App\Article\Entity\Article;
use App\Article\Event\ArticleCreated;
use App\Article\Message\EnrichArticleMessage;
use App\Article\Message\FetchFullTextMessage;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Service\DeduplicationServiceInterface;
use App\Article\ValueObject\ArticleFingerprint;
use App\Article\ValueObject\EnrichmentStatus;
use App\Article\ValueObject\FetchResult;
use App\Article\ValueObject\FullTextStatus;
use App\Article\ValueObject\PersistItemResult;
use App\Article\ValueObject\Url;
use App\Enrichment\Service\RuleBasedEnrichmentServiceInterface;
use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Source\Entity\Source;
use App\Source\Exception\FeedFetchException;
use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\FeedFetcherServiceInterface;
use App\Source\Service\FeedItem;
use App\Source\Service\FeedItemCollection;
use App\Source\Service\FeedParserServiceInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsMessageHandler]
final readonly class FetchSourceHandler
{
    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private SourceRepositoryInterface $sourceRepository,
        private FeedFetcherServiceInterface $feedFetcher,
        private FeedParserServiceInterface $feedParser,
        private DeduplicationServiceInterface $deduplication,
        private RuleBasedEnrichmentServiceInterface $enrichment,
        private EventDispatcherInterface $eventDispatcher,
        private MessageBusInterface $messageBus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private AiAvailabilityInterface $aiAvailability,
        private StoryClustererInterface $clusterer,
        #[Autowire('%env(bool:FULL_TEXT_FETCH_ENABLED)%')]
        private bool $fullTextEnabled = true,
    ) {
    }

    public function __invoke(FetchSourceMessage $message): void
    {
        $source = $this->sourceRepository->findById($message->sourceId);
        if (! $source instanceof Source || ! $source->isEnabled()) {
            return;
        }

        try {
            $feedContent = $this->feedFetcher->fetch($source->getFeedUrl());
            $items = $this->feedParser->parse($feedContent);
            $now = $this->clock->now();

            $result = $this->processItems($items, $source, $message->sourceId, $now);

            if ($result->source instanceof Source) {
                $result->source->recordSuccess($now);
                $this->articleRepository->flush();
                $this->dispatchArticleEvents($result->created);
                $this->logger->info('Fetched {source}: {count} new articles from {total} items', [
                    'source' => $result->source->getName(),
                    'count' => $result->persistedCount,
                    'total' => \count($items),
                ]);
            }
        } catch (FeedFetchException $e) {
            $source->recordFailure($e->getMessage(), $this->clock->now());
            $this->sourceRepository->flush();

            $this->logger->warning('Feed fetch failed for {source}: {error}', [
                'source' => $source->getName(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function processItems(FeedItemCollection $items, Source $source, int $sourceId, \DateTimeImmutable $now): FetchResult
    {
        $created = [];
        // Loaded with the first new article, then shared by all articles of this fetch
        $stories = $this->clusterer->recentCandidates();
        $duplicates = $this->deduplication->forSource($sourceId, $this->urlsOf($items));

        foreach ($items as $item) {
            $sanitizedUrl = Url::sanitize($item->url);
            $fingerprint = $this->fingerprintOf($item);

            if ($duplicates->isDuplicate($sanitizedUrl, $item->title, $fingerprint)) {
                continue;
            }

            $duplicates->remember($sanitizedUrl, $item->title, $fingerprint);
            $itemResult = $this->persistItem($item, $sanitizedUrl, $source, $sourceId, $now, $fingerprint);
            if (! $itemResult instanceof PersistItemResult) {
                return new FetchResult(\count($created), $created, null);
            }

            $source = $itemResult->source;
            if ($itemResult->article instanceof Article) {
                $created[] = new ArticleCreated($itemResult->article, $this->addToStory($itemResult->article, $stories));
            }
        }

        return new FetchResult(\count($created), $created, $source);
    }

    /**
     * @return list<string>
     */
    private function urlsOf(FeedItemCollection $items): array
    {
        $urls = [];
        foreach ($items as $item) {
            $urls[] = Url::sanitize($item->url);
        }

        return $urls;
    }

    /**
     * Before ArticleCreated, so a story never shows up as a second card first. Clustering is an extra: when it
     * fails, the article stays single. Returns whether the article joined a story.
     */
    private function addToStory(Article $article, StoryCandidateSet $stories): bool
    {
        try {
            return $this->clusterer->cluster(StoryArticle::fromArticle($article), $stories) !== null;
        } catch (\Throwable $e) {
            $this->logger->warning('Story clustering failed for article {id}: {error}', [
                'id' => $article->getId(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function fingerprintOf(FeedItem $item): ?string
    {
        return $item->contentText !== null
            ? ArticleFingerprint::fromContent($item->contentText)->value
            : null;
    }

    private function persistItem(
        FeedItem $item,
        string $sanitizedUrl,
        Source $source,
        int $sourceId,
        \DateTimeImmutable $now,
        ?string $fingerprint,
    ): ?PersistItemResult {
        try {
            $article = new Article($item->title, $sanitizedUrl, $source, $now);
            $article->setContentRaw($item->contentRaw);
            $article->setContentText($item->contentText);
            $article->setPublishedAt($item->publishedAt);
            $article->setFingerprint($fingerprint);

            $this->enrichment->enrich($article, $item, $source);
            $this->applyPipelineStatus($article);
            $this->articleRepository->save($article, flush: true);

            $this->dispatchEnrichMessage($article);

            return new PersistItemResult($article, $source);
        } catch (\Throwable $e) {
            $this->logger->debug('Skipped article "{url}": {error}', [
                'url' => $sanitizedUrl,
                'error' => $e->getMessage(),
            ]);

            if (! $this->articleRepository->isConnectionHealthy()) {
                return null;
            }

            $this->articleRepository->clear();
            $source = $this->sourceRepository->findById($sourceId);

            return $source instanceof Source ? new PersistItemResult(null, $source) : null;
        }
    }

    /**
     * Without full text and without AI, phase 2 would only repeat the rule-based enrichment done here.
     */
    private function needsPhaseTwo(): bool
    {
        return $this->fullTextEnabled || $this->aiAvailability->isAvailable();
    }

    private function applyPipelineStatus(Article $article): void
    {
        // The status only moves forward: null → pending → complete
        $article->setEnrichmentStatus(EnrichmentStatus::Pending);
        if (! $this->needsPhaseTwo()) {
            $article->completeEnrichment($this->clock->now());
        }

        if ($this->fullTextEnabled) {
            $article->setFullTextStatus(FullTextStatus::Pending);
        }
    }

    private function dispatchEnrichMessage(Article $article): void
    {
        $articleId = $article->getId();
        if ($articleId === null || ! $this->needsPhaseTwo()) {
            return;
        }

        $correlationId = bin2hex(random_bytes(16));

        if ($this->fullTextEnabled) {
            $this->messageBus->dispatch(new FetchFullTextMessage($articleId, $correlationId));
        } else {
            $this->messageBus->dispatch(new EnrichArticleMessage($articleId, $correlationId));
        }
    }

    /**
     * @param list<ArticleCreated> $events
     */
    private function dispatchArticleEvents(array $events): void
    {
        foreach ($events as $event) {
            $this->eventDispatcher->dispatch($event);
        }
    }
}
