<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Service\EmbeddingBreakerInterface;
use App\Chat\Service\EmbeddingService;
use App\Chat\Service\EmbeddingServiceInterface;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\AI\ValueObject\ModelQualityCategory;
use App\Shared\Service\QueueDepthServiceInterface;
use App\Shared\ValueObject\PipelineOverview;
use App\Shared\ValueObject\PipelineState;
use App\Source\Repository\SourceRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PipelineStatusController
{
    public function __construct(
        private ControllerHelper $controller,
        private SourceRepositoryInterface $sourceRepository,
        private ArticleRepositoryInterface $articleRepository,
        private QueueDepthServiceInterface $queueDepthService,
        private ModelQualityTrackerInterface $modelQualityTracker,
        private ClockInterface $clock,
        private EmbeddingServiceInterface $embeddingService,
        private EmbeddingBreakerInterface $embeddingBreaker,
    ) {
    }

    #[Route('/settings/pipelines', name: 'app_pipelines', methods: ['GET'])]
    public function __invoke(): Response
    {
        $health = $this->sourceRepository->countByHealth();
        $enabled = $this->sourceRepository->countEnabled();
        $total = $this->sourceRepository->countAll();
        $now = $this->clock->now();
        $feedStats = [
            'total' => $total,
            'enabled' => $enabled,
            'disabled' => $total - $enabled,
            'healthy' => $health['healthy'],
            'degraded' => $health['degraded'],
            'failing' => $health['failing'],
        ];
        $pipelineStats = $this->articleRepository->getPipelineStats($now->modify('-24 hours'));
        $throughput = $this->articleRepository->getEnrichmentThroughput($now, 24);
        $enrichQueueDepth = $this->queueDepthService->getEnrichQueueDepth();
        $embeddingModel = $this->embeddingService->getModel();
        $dimensionMismatch = $this->embeddingBreaker->dimensionMismatch($embeddingModel);
        $embeddingStats = $this->articleRepository->getEmbeddingStats($embeddingModel);
        $sentimentStats = $this->articleRepository->getSentimentStats();

        return $this->controller->render('settings/pipelines.html.twig', [
            'overview' => new PipelineOverview([
                PipelineState::feeds($feedStats),
                PipelineState::fullText($pipelineStats['failed_fulltext'], $pipelineStats['pending_fulltext']),
                PipelineState::enrichment($enrichQueueDepth, $throughput->total),
                PipelineState::embeddings(
                    $embeddingStats,
                    $dimensionMismatch,
                    EmbeddingService::DIMENSIONS,
                    $this->embeddingBreaker->isPaused($embeddingModel),
                ),
                PipelineState::sentiment($sentimentStats),
            ]),
            'feedStats' => $feedStats,
            'sources' => $this->sourceRepository->findAllOrderedByHealth(),
            'fullTextStats' => $this->buildFullTextStats(),
            'enrichmentStats' => $this->articleRepository->getEnrichmentStats(),
            'throughput' => $throughput,
            'enrichQueueDepth' => $enrichQueueDepth,
            'backgroundQueueDepth' => $this->queueDepthService->getBackgroundQueueDepth(),
            'modelStats' => $this->modelQualityTracker->getStatsByCategory(ModelQualityCategory::Enrichment),
            'embeddingModel' => $embeddingModel,
            'embeddingDimensionMismatch' => $dimensionMismatch,
            'embeddingColumnDimensions' => EmbeddingService::DIMENSIONS,
            'embeddingStats' => $embeddingStats,
            'sentimentStats' => $sentimentStats,
            'sentimentDistribution' => $this->articleRepository->getSentimentDistribution(
                $now->modify('-7 days'),
            ),
        ]);
    }

    /**
     * @return array{total: int, fetched: int, failed: int, pending: int, skipped: int, noStatus: int, successRate: float}
     */
    private function buildFullTextStats(): array
    {
        $raw = $this->articleRepository->getFullTextStats();
        $attempted = $raw['fetched'] + $raw['failed'];
        $successRate = $attempted > 0 ? round($raw['fetched'] / $attempted * 100, 1) : 0.0;

        return [
            'total' => $raw['total'],
            'fetched' => $raw['fetched'],
            'failed' => $raw['failed'],
            'pending' => $raw['pending'],
            'skipped' => $raw['skipped'],
            'noStatus' => $raw['no_status'],
            'successRate' => $successRate,
        ];
    }
}
