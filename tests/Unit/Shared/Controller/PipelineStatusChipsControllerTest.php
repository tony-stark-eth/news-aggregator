<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Controller;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Controller\PipelineStatusChipsController;
use App\Shared\ValueObject\PipelineStatusSummary;
use App\Source\Repository\SourceRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
final class PipelineStatusChipsControllerTest extends TestCase
{
    public function testRendersTheSummaryOfTheLast24Hours(): void
    {
        $sources = $this->createStub(SourceRepositoryInterface::class);
        $sources->method('countByHealth')->willReturn([
            'healthy' => 18,
            'degraded' => 0,
            'failing' => 1,
            'disabled_health' => 2,
        ]);

        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())
            ->method('getPipelineStats')
            ->with(new \DateTimeImmutable('2026-12-01 12:00:00'))
            ->willReturn([
                'pending_fulltext' => 2,
                'pending_enrichment' => 5,
                'failed_fulltext' => 40,
            ]);

        $response = new Response('chips');
        $helper = $this->createMock(ControllerHelper::class);
        $helper->expects(self::once())
            ->method('render')
            ->with('components/_pipeline_status.html.twig', [
                'status' => new PipelineStatusSummary(18, 0, 1, 7, 40),
            ])
            ->willReturn($response);

        $controller = new PipelineStatusChipsController(
            $helper,
            $sources,
            $articles,
            new MockClock(new \DateTimeImmutable('2026-12-02 12:00:00')),
        );

        self::assertSame($response, $controller());
    }
}
