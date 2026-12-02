<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\ValueObject\PipelineStatusSummary;
use App\Source\Repository\SourceRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The status chips of the top bar (templates/components/_pipeline_status.html.twig). The page loads
 * them with htmx after rendering and refreshes them every minute, so no page waits for the counts.
 */
final readonly class PipelineStatusChipsController
{
    public function __construct(
        private ControllerHelper $controller,
        private SourceRepositoryInterface $sourceRepository,
        private ArticleRepositoryInterface $articleRepository,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/settings/pipelines/status', name: 'app_pipelines_status', methods: ['GET'])]
    public function __invoke(): Response
    {
        $summary = PipelineStatusSummary::fromCounts(
            $this->sourceRepository->countByHealth(),
            $this->articleRepository->getPipelineStats($this->clock->now()->modify('-24 hours')),
        );

        return $this->controller->render('components/_pipeline_status.html.twig', [
            'status' => $summary,
        ]);
    }
}
