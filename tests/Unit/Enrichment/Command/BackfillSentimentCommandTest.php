<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Command;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Enrichment\Command\BackfillSentimentCommand;
use App\Enrichment\Message\ScoreSentimentMessage;
use App\Shared\Service\QueueDepthServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(BackfillSentimentCommand::class)]
#[UsesClass(ScoreSentimentMessage::class)]
final class BackfillSentimentCommandTest extends TestCase
{
    private MockObject&ArticleRepositoryInterface $articleRepository;

    /**
     * @var list<string>
     */
    private array $events = [];

    private int $queueDepth = 0;

    protected function setUp(): void
    {
        $this->articleRepository = $this->createMock(ArticleRepositoryInterface::class);
    }

    public function testMarksTheArticlesAndThenDispatchesTheirJobs(): void
    {
        $this->articleRepository->expects(self::once())->method('findIdsWithoutSentiment')->with(500)->willReturn([8, 9]);
        $this->articleRepository->expects(self::once())->method('markSentimentRequested')
            ->with([8, 9], new \DateTimeImmutable('2026-12-02 12:00:00'))
            ->willReturnCallback(function (): void {
                $this->events[] = 'mark';
            });

        $tester = $this->execute([]);

        self::assertSame(['mark', 'job 8', 'job 9'], $this->events);
        self::assertStringContainsString('Dispatched 2 sentiment scoring jobs.', $tester->getDisplay());
    }

    public function testNothingToDo(): void
    {
        $this->articleRepository->method('findIdsWithoutSentiment')->willReturn([]);
        $this->articleRepository->expects(self::never())->method('markSentimentRequested');

        $tester = $this->execute([]);

        self::assertStringContainsString('No article is waiting for a sentiment score.', $tester->getDisplay());
    }

    public function testDryRunShowsCountWithoutDispatching(): void
    {
        $this->articleRepository->method('findIdsWithoutSentiment')->willReturn([1, 2, 3]);
        $this->articleRepository->expects(self::never())->method('markSentimentRequested');

        $tester = $this->execute([
            '--dry-run' => true,
        ]);

        self::assertSame([], $this->events);
        self::assertStringContainsString('Found 3 articles without sentiment (dry run).', $tester->getDisplay());
    }

    public function testZeroLimitUsesHighDefault(): void
    {
        $this->articleRepository->expects(self::once())->method('findIdsWithoutSentiment')->with(100_000)->willReturn([]);

        $this->execute([
            '--limit' => '0',
        ]);
    }

    public function testFillsTheBackgroundQueueOnlyUpToTheMaximumDepth(): void
    {
        $this->queueDepth = 60;
        $this->articleRepository->expects(self::once())->method('findIdsWithoutSentiment')->with(40)->willReturn([]);

        $this->execute([
            '--limit' => '100',
            '--max-queue-depth' => '100',
        ]);
    }

    public function testTheLimitStaysWhenTheQueueHasMoreRoom(): void
    {
        $this->articleRepository->expects(self::once())->method('findIdsWithoutSentiment')->with(20)->willReturn([]);

        $this->execute([
            '--limit' => '20',
            '--max-queue-depth' => '100',
        ]);
    }

    public function testDispatchesNothingWhenTheQueueIsFull(): void
    {
        $this->queueDepth = 100;
        $this->articleRepository->expects(self::never())->method('findIdsWithoutSentiment');

        $tester = $this->execute([
            '--max-queue-depth' => '100',
        ]);

        self::assertStringContainsString('The background queue is full', $tester->getDisplay());
    }

    /**
     * @param array<string, string|bool> $input
     */
    private function execute(array $input): CommandTester
    {
        $queueDepth = $this->createStub(QueueDepthServiceInterface::class);
        $queueDepth->method('getBackgroundQueueDepth')->willReturnCallback(fn (): int => $this->queueDepth);

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            self::assertInstanceOf(ScoreSentimentMessage::class, $message);
            $this->events[] = 'job ' . $message->articleId;

            return new Envelope($message);
        });

        $tester = new CommandTester(new BackfillSentimentCommand(
            $this->articleRepository,
            $bus,
            $queueDepth,
            new MockClock('2026-12-02 12:00:00'),
        ));
        $tester->execute($input);

        self::assertSame(0, $tester->getStatusCode());

        return $tester;
    }
}
