<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ModelCallRecorderInterface;
use App\Shared\AI\Service\ModelDiscoveryServiceInterface;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\AI\ValueObject\ModelQualityCategory;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class AiStatsController
{
    /**
     * Window of the call durations table
     */
    private const int CALL_HOURS = 24;

    public function __construct(
        private ControllerHelper $controller,
        private ModelQualityTrackerInterface $qualityTracker,
        private ModelDiscoveryServiceInterface $modelDiscovery,
        private AiEndpoint $endpoint,
        private ModelCallRecorderInterface $callRecorder,
        private string $blockedModels = '',
    ) {
    }

    #[Route('/stats/ai', name: 'app_ai_stats')]
    public function __invoke(): Response
    {
        $blockedList = $this->blockedModels !== ''
            ? array_map(trim(...), explode(',', $this->blockedModels))
            : [];

        return $this->controller->render('stats/ai.html.twig', [
            'enrichmentStats' => $this->qualityTracker->getStatsByCategory(ModelQualityCategory::Enrichment),
            'chatStats' => $this->qualityTracker->getStatsByCategory(ModelQualityCategory::Chat),
            'embeddingStats' => $this->qualityTracker->getStatsByCategory(ModelQualityCategory::Embedding),
            'callStats' => $this->callRecorder->statsForLastHours(self::CALL_HOURS),
            'callHours' => self::CALL_HOURS,
            'freeModels' => $this->modelDiscovery->discoverFreeModels(),
            'primaryModel' => $this->endpoint->primaryModel(),
            'blockedModels' => $blockedList,
            'paidFallbackModel' => $this->endpoint->paidFallbackModel(),
        ]);
    }
}
