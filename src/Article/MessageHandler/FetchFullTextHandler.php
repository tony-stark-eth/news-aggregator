<?php

declare(strict_types=1);

namespace App\Article\MessageHandler;

use App\Article\Entity\Article;
use App\Article\Message\EnrichArticleMessage;
use App\Article\Message\FetchFullTextMessage;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Service\ArticleContentFetcherServiceInterface;
use App\Article\Service\DomainRateLimiterServiceInterface;
use App\Article\Service\ReadabilityExtractorServiceInterface;
use App\Article\ValueObject\FullTextStatus;
use App\Source\Entity\Source;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class FetchFullTextHandler
{
    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private ArticleContentFetcherServiceInterface $contentFetcher,
        private ReadabilityExtractorServiceInterface $readabilityExtractor,
        private DomainRateLimiterServiceInterface $domainRateLimiter,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
        private ClockInterface $clock,
        #[Autowire('%env(bool:FULL_TEXT_FETCH_ENABLED)%')]
        private bool $fullTextEnabled,
    ) {
    }

    public function __invoke(FetchFullTextMessage $message): void
    {
        $correlationId = $message->correlationId;
        $article = $this->articleRepository->findById($message->articleId);
        if (! $article instanceof Article) {
            return;
        }

        if ($article->getFullTextStatus() !== FullTextStatus::Pending) {
            return;
        }

        if (! $this->fullTextEnabled) {
            $this->skipArticle($article, $correlationId);

            return;
        }

        if (! $article->getSource()->isFullTextEnabled()) {
            $this->skipArticle($article, $correlationId);

            return;
        }

        $this->fetchAndExtract($article, $correlationId);
    }

    private function skipArticle(Article $article, string $correlationId): void
    {
        $article->setFullTextStatus(FullTextStatus::Skipped);
        $this->articleRepository->flush();
        $this->dispatchEnrich($article, $correlationId);
    }

    private function fetchAndExtract(Article $article, string $correlationId): void
    {
        try {
            $this->domainRateLimiter->waitForDomain($article->getUrl());
            $html = $this->contentFetcher->fetch($article->getUrl());
            $result = $this->readabilityExtractor->extract($html, $article->getUrl());

            if ($result->success) {
                $article->setContentFullText($result->textContent);
                $article->setContentFullHtml($result->htmlContent);
                $article->setContentText($result->textContent);
                $article->setFullTextStatus(FullTextStatus::Fetched);
                $article->getSource()->recordFullTextSuccess();

                $this->logger->info('Full-text fetched for article {id}', [
                    'id' => $article->getId(),
                    'url' => $article->getUrl(),
                    'correlation_id' => $correlationId,
                ]);
            } else {
                $this->markFailed($article);

                $this->logger->warning('Full-text extraction failed for article {id}', [
                    'id' => $article->getId(),
                    'url' => $article->getUrl(),
                    'correlation_id' => $correlationId,
                ]);
            }
        } catch (\Throwable $e) {
            $this->markFailed($article);

            $this->logger->warning('Full-text fetch error for article {id}: {error}', [
                'id' => $article->getId(),
                'url' => $article->getUrl(),
                'error' => $e->getMessage(),
                'correlation_id' => $correlationId,
            ]);
        }

        $this->articleRepository->flush();
        $this->dispatchEnrich($article, $correlationId);
    }

    private function markFailed(Article $article): void
    {
        $article->setFullTextStatus(FullTextStatus::Failed);

        $source = $article->getSource();
        if ($source->recordFullTextFailure($this->clock->now())) {
            $this->logger->warning('Full text switched off for source {source} after {count} failed fetches in a row', [
                'source' => $source->getName(),
                'count' => Source::FULL_TEXT_FAILURE_LIMIT,
            ]);
        }
    }

    private function dispatchEnrich(Article $article, string $correlationId): void
    {
        $articleId = $article->getId();
        if ($articleId !== null) {
            $this->messageBus->dispatch(new EnrichArticleMessage($articleId, $correlationId));
        }
    }
}
