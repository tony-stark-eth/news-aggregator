<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Controller;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\ValueObject\EnrichmentThroughput;
use App\Chat\Service\EmbeddingBreakerInterface;
use App\Chat\Service\EmbeddingServiceInterface;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\AI\ValueObject\ModelQualityStatsMap;
use App\Shared\Controller\PipelineStatusController;
use App\Shared\Service\QueueDepthServiceInterface;
use App\Shared\ValueObject\PipelineOverview;
use App\Shared\ValueObject\PipelineState;
use App\Source\Repository\SourceRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
final class PipelineStatusControllerTest extends TestCase
{
    private ControllerHelper&MockObject $controllerHelper;

    private SourceRepositoryInterface&MockObject $sourceRepository;

    private ArticleRepositoryInterface&MockObject $articleRepository;

    private QueueDepthServiceInterface&MockObject $queueDepthService;

    private ModelQualityTrackerInterface&MockObject $modelQualityTracker;

    private PipelineStatusController $controller;

    protected function setUp(): void
    {
        $this->controllerHelper = $this->createMock(ControllerHelper::class);
        $this->sourceRepository = $this->createMock(SourceRepositoryInterface::class);
        $this->articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $this->queueDepthService = $this->createMock(QueueDepthServiceInterface::class);
        $this->modelQualityTracker = $this->createMock(ModelQualityTrackerInterface::class);
        $embeddingService = $this->createStub(EmbeddingServiceInterface::class);
        $embeddingService->method('getModel')->willReturn('embed-model');
        $embeddingBreaker = $this->createStub(EmbeddingBreakerInterface::class);
        $embeddingBreaker->method('dimensionMismatch')->willReturnMap([['embed-model', 768]]);
        $embeddingBreaker->method('isPaused')->willReturnMap([['embed-model', true]]);

        $this->controller = new PipelineStatusController(
            $this->controllerHelper,
            $this->sourceRepository,
            $this->articleRepository,
            $this->queueDepthService,
            $this->modelQualityTracker,
            new MockClock(new \DateTimeImmutable('2026-04-12 12:00:00')),
            $embeddingService,
            $embeddingBreaker,
        );
    }

    public function testInvokeRendersTemplate(): void
    {
        $this->sourceRepository->method('countByHealth')->willReturn([
            'healthy' => 3,
            'degraded' => 1,
            'failing' => 0,
            'disabled_health' => 0,
        ]);
        $this->sourceRepository->method('countEnabled')->willReturn(4);
        $this->sourceRepository->method('countAll')->willReturn(5);
        $this->sourceRepository->method('findAllOrderedByHealth')->willReturn([]);

        $this->articleRepository->method('getFullTextStats')->willReturn([
            'total' => 100,
            'fetched' => 80,
            'failed' => 5,
            'pending' => 10,
            'skipped' => 3,
            'no_status' => 2,
        ]);
        $this->articleRepository->method('getEnrichmentStats')->willReturn([
            'total' => 100,
            'ai' => 60,
            'rule_based' => 30,
            'pending' => 5,
            'complete' => 90,
            'no_method' => 10,
        ]);
        $this->articleRepository->expects(self::once())->method('getEmbeddingStats')
            ->with('embed-model')
            ->willReturn([
                'total' => 100,
                'with_embedding' => 50,
                'outdated' => 30,
                'without_embedding' => 20,
            ]);
        $this->articleRepository->method('getSentimentStats')->willReturn([
            'total' => 100,
            'scored' => 40,
            'unscored' => 60,
            'waiting' => 40,
        ]);
        $this->articleRepository->expects(self::once())->method('getPipelineStats')
            ->with(new \DateTimeImmutable('2026-04-11 12:00:00'))
            ->willReturn([
                'pending_fulltext' => 4,
                'pending_enrichment' => 1,
                'failed_fulltext' => 2,
            ]);
        $throughput = new EnrichmentThroughput(24, 48, 12, 300, 900);
        $this->articleRepository->expects(self::once())->method('getEnrichmentThroughput')
            ->with(new \DateTimeImmutable('2026-04-12 12:00:00'), 24)
            ->willReturn($throughput);
        $this->articleRepository->method('getSentimentDistribution')->willReturn([
            'average' => 0.15,
            'positive' => 20,
            'neutral' => 15,
            'negative' => 5,
        ]);

        $this->queueDepthService->method('getEnrichQueueDepth')->willReturn(3);
        $this->queueDepthService->method('getBackgroundQueueDepth')->willReturn(9);
        $this->modelQualityTracker->method('getStatsByCategory')
            ->willReturn(new ModelQualityStatsMap([]));

        $expectedResponse = new Response('ok');
        $this->controllerHelper->expects(self::once())
            ->method('render')
            ->with('settings/pipelines.html.twig', self::callback(static function (array $params) use ($throughput): bool {
                /** @var array{total: int, enabled: int} $feedStats */
                $feedStats = $params['feedStats'];
                /** @var array{successRate: float} $fullTextStats */
                $fullTextStats = $params['fullTextStats'];
                /** @var array{outdated: int} $embeddingStats */
                $embeddingStats = $params['embeddingStats'];

                $overview = $params['overview'];
                if (! $overview instanceof PipelineOverview) {
                    return false;
                }
                $sentences = array_map(static fn (PipelineState $state): string => $state->sentence, $overview->states);

                return $sentences === [
                    '1 source is degraded.',
                    '2 pages could not be fetched in the last 24 hours.',
                    '3 articles are queued.',
                    'The model returns 768 dimensions, the column holds 2048.',
                    '60 articles are not scored yet.',
                ]
                    && isset($params['feedStats'], $params['sources'], $params['fullTextStats'], $params['enrichmentStats'], $params['enrichQueueDepth'], $params['modelStats'], $params['embeddingStats'], $params['sentimentStats'], $params['sentimentDistribution'])
                    && $feedStats['total'] === 5
                    && $feedStats['enabled'] === 4
                    && $fullTextStats['successRate'] === 94.1
                    && $params['enrichQueueDepth'] === 3
                    && $params['backgroundQueueDepth'] === 9
                    && $params['embeddingModel'] === 'embed-model'
                    && $params['embeddingDimensionMismatch'] === 768
                    && $params['embeddingColumnDimensions'] === 2048
                    && $embeddingStats['outdated'] === 30
                    && $params['throughput'] === $throughput;
            }))
            ->willReturn($expectedResponse);

        $response = ($this->controller)();

        self::assertSame($expectedResponse, $response);
    }

    public function testFullTextSuccessRateIsZeroWhenNoAttempted(): void
    {
        $this->sourceRepository->method('countByHealth')->willReturn([
            'healthy' => 0,
            'degraded' => 0,
            'failing' => 0,
            'disabled_health' => 0,
        ]);
        $this->sourceRepository->method('countEnabled')->willReturn(0);
        $this->sourceRepository->method('countAll')->willReturn(0);
        $this->sourceRepository->method('findAllOrderedByHealth')->willReturn([]);

        $this->articleRepository->method('getFullTextStats')->willReturn([
            'total' => 0,
            'fetched' => 0,
            'failed' => 0,
            'pending' => 0,
            'skipped' => 0,
            'no_status' => 0,
        ]);
        $this->articleRepository->method('getEnrichmentStats')->willReturn([
            'total' => 0,
            'ai' => 0,
            'rule_based' => 0,
            'pending' => 0,
            'complete' => 0,
            'no_method' => 0,
        ]);
        $this->articleRepository->method('getEmbeddingStats')->willReturn([
            'total' => 0,
            'with_embedding' => 0,
            'outdated' => 0,
            'without_embedding' => 0,
        ]);
        $this->articleRepository->method('getSentimentStats')->willReturn([
            'total' => 0,
            'scored' => 0,
            'unscored' => 0,
            'waiting' => 0,
        ]);
        $this->articleRepository->method('getPipelineStats')->willReturn([
            'pending_fulltext' => 0,
            'pending_enrichment' => 0,
            'failed_fulltext' => 0,
        ]);
        $this->articleRepository->method('getEnrichmentThroughput')->willReturn(new EnrichmentThroughput(24, 0, 0, null, null));
        $this->articleRepository->method('getSentimentDistribution')->willReturn([
            'average' => 0.0,
            'positive' => 0,
            'neutral' => 0,
            'negative' => 0,
        ]);

        $this->queueDepthService->method('getEnrichQueueDepth')->willReturn(0);
        $this->modelQualityTracker->method('getStatsByCategory')
            ->willReturn(new ModelQualityStatsMap([]));

        $this->controllerHelper->expects(self::once())
            ->method('render')
            ->with('settings/pipelines.html.twig', self::callback(static function (array $params): bool {
                /** @var array{successRate: float} $fullTextStats */
                $fullTextStats = $params['fullTextStats'];

                return $fullTextStats['successRate'] === 0.0;
            }))
            ->willReturn(new Response('ok'));

        ($this->controller)();
    }
}
