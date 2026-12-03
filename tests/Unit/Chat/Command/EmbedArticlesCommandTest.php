<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Command;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Command\EmbedArticlesCommand;
use App\Chat\Message\GenerateEmbeddingMessage;
use App\Chat\Service\EmbeddingBreakerInterface;
use App\Chat\Service\EmbeddingServiceInterface;
use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ApiKeyAiAvailability;
use App\Shared\Service\QueueDepthServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(EmbedArticlesCommand::class)]
#[UsesClass(ApiKeyAiAvailability::class)]
final class EmbedArticlesCommandTest extends TestCase
{
    private const string NOW = '2026-12-02 12:00:00';

    private MockObject&ArticleRepositoryInterface $articleRepository;

    /**
     * @var list<string>
     */
    private array $events = [];

    private bool $paused = false;

    private int $queueDepth = 0;

    private string $apiKey = 'sk-test';

    protected function setUp(): void
    {
        $this->articleRepository = $this->createMock(ArticleRepositoryInterface::class);
    }

    public function testMarksTheArticlesAndThenDispatchesTheirJobs(): void
    {
        $this->expectSelection(200, [1, 2, 3]);
        $this->articleRepository->expects(self::once())->method('markEmbeddingRequested')
            ->with([1, 2, 3], new \DateTimeImmutable(self::NOW))
            ->willReturnCallback(function (): void {
                $this->events[] = 'mark';
            });

        $tester = $this->execute([]);

        self::assertSame(['mark', 'job 1', 'job 2', 'job 3'], $this->events);
        self::assertStringContainsString('Dispatched 3 embedding jobs for embed-model.', $tester->getDisplay());
    }

    public function testDispatchesNothingWithoutAnApiKey(): void
    {
        $this->apiKey = '';
        $this->articleRepository->expects(self::never())->method('findIdsNeedingEmbedding');
        $this->articleRepository->expects(self::never())->method('markEmbeddingRequested');

        $tester = $this->execute([]);

        self::assertSame([], $this->events);
        self::assertStringContainsString('No AI endpoint or no embedding model configured', $tester->getDisplay());
    }

    public function testLeavesOutArticlesQueuedWithinTheRetryTime(): void
    {
        $this->articleRepository->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', 200, new \DateTimeImmutable('2026-12-02 11:00:00'))
            ->willReturn([]);
        $this->articleRepository->expects(self::never())->method('markEmbeddingRequested');

        $tester = $this->execute([]);

        self::assertStringContainsString('No articles need embeddings from embed-model.', $tester->getDisplay());
    }

    public function testDryRunShowsCountWithoutDispatching(): void
    {
        $this->paused = true;
        $this->expectSelection(200, [1, 2]);
        $this->articleRepository->expects(self::never())->method('markEmbeddingRequested');

        $tester = $this->execute([
            '--dry-run' => true,
        ]);

        self::assertSame([], $this->events);
        self::assertStringContainsString('Found 2 articles without an embedding from embed-model (dry run).', $tester->getDisplay());
    }

    public function testCustomLimitIsPassedToRepository(): void
    {
        $this->expectSelection(50, []);

        $this->execute([
            '--limit' => '50',
        ]);
    }

    public function testZeroLimitUsesHighDefault(): void
    {
        $this->expectSelection(10_000, []);

        $this->execute([
            '--limit' => '0',
        ]);
    }

    public function testDispatchesNothingWhileTheModelIsPaused(): void
    {
        $this->paused = true;
        $this->articleRepository->expects(self::never())->method('findIdsNeedingEmbedding');

        $tester = $this->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('embed-model is paused after repeated failures', $tester->getDisplay());
    }

    public function testFillsTheBackgroundQueueOnlyUpToTheMaximumDepth(): void
    {
        $this->queueDepth = 7;
        $this->expectSelection(3, [4, 5, 6]);

        $this->execute([
            '--limit' => '10',
            '--max-queue-depth' => '10',
        ]);

        self::assertSame(['job 4', 'job 5', 'job 6'], $this->events);
    }

    public function testTheLimitStaysWhenTheQueueHasMoreRoom(): void
    {
        $this->queueDepth = 1;
        $this->expectSelection(5, []);

        $this->execute([
            '--limit' => '5',
            '--max-queue-depth' => '10',
        ]);
    }

    public function testDispatchesNothingWhenTheQueueIsFull(): void
    {
        $this->queueDepth = 12;
        $this->articleRepository->expects(self::never())->method('findIdsNeedingEmbedding');

        $tester = $this->execute([
            '--max-queue-depth' => '10',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('The background queue is full', $tester->getDisplay());
    }

    /**
     * @param list<int> $ids
     */
    private function expectSelection(int $limit, array $ids): void
    {
        $this->articleRepository->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', $limit, self::isInstanceOf(\DateTimeImmutable::class))
            ->willReturn($ids);
    }

    /**
     * @param array<string, string|bool> $input
     */
    private function execute(array $input): CommandTester
    {
        $embeddingService = $this->createStub(EmbeddingServiceInterface::class);
        $embeddingService->method('getModel')->willReturn('embed-model');

        $breaker = $this->createStub(EmbeddingBreakerInterface::class);
        $breaker->method('isPaused')->willReturnCallback(fn (string $model): bool => $model === 'embed-model' && $this->paused);

        $queueDepth = $this->createStub(QueueDepthServiceInterface::class);
        $queueDepth->method('getBackgroundQueueDepth')->willReturnCallback(fn (): int => $this->queueDepth);

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            self::assertInstanceOf(GenerateEmbeddingMessage::class, $message);
            $this->events[] = 'job ' . $message->articleId;

            return new Envelope($message);
        });

        $tester = new CommandTester(new EmbedArticlesCommand(
            $this->articleRepository,
            $bus,
            $embeddingService,
            $breaker,
            $queueDepth,
            new MockClock(self::NOW),
            new ApiKeyAiAvailability(new AiEndpoint(openRouterApiKey: $this->apiKey)),
        ));
        $tester->execute($input);

        self::assertSame(0, $tester->getStatusCode());

        return $tester;
    }
}
