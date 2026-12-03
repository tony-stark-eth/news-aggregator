<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Command;

use App\Enrichment\Command\CompareCoverageCommand;
use App\Enrichment\Coverage\CoverageBudgetInterface;
use App\Enrichment\Coverage\CoverageDispatcherInterface;
use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CompareCoverageCommand::class)]
final class CompareCoverageCommandTest extends TestCase
{
    public function testWithoutAnAiEndpointNothingIsQueued(): void
    {
        $dispatcher = $this->createMock(CoverageDispatcherInterface::class);
        $dispatcher->expects(self::never())->method(self::anything());
        $budget = $this->createMock(CoverageBudgetInterface::class);
        $budget->expects(self::never())->method(self::anything());

        $tester = $this->tester($dispatcher, $budget, aiAvailable: false);
        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('No AI endpoint configured', $tester->getDisplay());
    }

    public function testAtTheDailyLimitNothingIsQueued(): void
    {
        $dispatcher = $this->createMock(CoverageDispatcherInterface::class);
        $dispatcher->expects(self::never())->method(self::anything());

        $tester = $this->tester($dispatcher, $this->budget(0));
        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('daily limit of coverage comparisons is reached', $tester->getDisplay());
        self::assertStringNotContainsString('background queue', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string>, int, int}>
     */
    public static function limitProvider(): iterable
    {
        yield 'the default limit' => [[], 40, 3];
        yield 'a given limit' => [[
            '--limit' => '7',
        ], 40, 7];
        yield 'what is left of the daily limit' => [[
            '--limit' => '7',
        ], 2, 2];
        yield 'the room in the queue' => [[
            '--limit' => '7',
            '--max-queue-depth' => '20',
        ], 40, 5];
        yield 'one left' => [[
            '--limit' => '7',
            '--max-queue-depth' => '16',
        ], 40, 1];
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('limitProvider')]
    public function testQueuesUpToTheSmallestLimit(array $options, int $remaining, int $expected): void
    {
        $dispatcher = $this->createMock(CoverageDispatcherInterface::class);
        $dispatcher->expects(self::once())->method('dispatch')->with($expected)->willReturn([4, 9]);
        $dispatcher->expects(self::never())->method('candidates');

        $tester = $this->tester($dispatcher, $this->budget($remaining), queueDepth: 15);
        $tester->execute($options);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Dispatched 2 coverage comparison jobs.', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function fullQueueProvider(): iterable
    {
        yield 'a full queue' => [[
            '--max-queue-depth' => '15',
        ]];
        yield 'an overfull queue' => [[
            '--max-queue-depth' => '10',
        ]];
        yield 'a limit of zero' => [[
            '--limit' => '0',
        ]];
        yield 'a negative limit' => [[
            '--limit' => '-3',
        ]];
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('fullQueueProvider')]
    public function testAFullQueueOrNoLimitQueuesNothing(array $options): void
    {
        $dispatcher = $this->createMock(CoverageDispatcherInterface::class);
        $dispatcher->expects(self::never())->method(self::anything());

        $tester = $this->tester($dispatcher, $this->budget(40), queueDepth: 15);
        $tester->execute($options);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('The background queue is full', $tester->getDisplay());
    }

    public function testADryRunListsTheStoriesWithoutQueuing(): void
    {
        $dispatcher = $this->createMock(CoverageDispatcherInterface::class);
        $dispatcher->expects(self::once())->method('candidates')->with(3)->willReturn([4, 9]);
        $dispatcher->expects(self::never())->method('dispatch');

        $tester = $this->tester($dispatcher, $this->budget(40));
        $tester->execute([
            '--dry-run' => true,
        ]);

        self::assertStringContainsString('Found 2 stories for a coverage comparison (dry run): 4, 9', $tester->getDisplay());
    }

    public function testWithoutStoriesItSaysSo(): void
    {
        $dispatcher = $this->createStub(CoverageDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturn([]);

        $tester = $this->tester($dispatcher, $this->budget(40));
        $tester->execute([]);

        self::assertStringContainsString('No story is waiting for a coverage comparison.', $tester->getDisplay());
        self::assertStringNotContainsString('Dispatched', $tester->getDisplay());
    }

    public function testADryRunWithoutStoriesSaysSo(): void
    {
        $dispatcher = $this->createStub(CoverageDispatcherInterface::class);
        $dispatcher->method('candidates')->willReturn([]);

        $tester = $this->tester($dispatcher, $this->budget(40));
        $tester->execute([
            '--dry-run' => true,
        ]);

        self::assertStringContainsString('No story is waiting for a coverage comparison.', $tester->getDisplay());
        self::assertStringNotContainsString('dry run', $tester->getDisplay());
    }

    private function budget(int $remaining): CoverageBudgetInterface
    {
        $budget = $this->createMock(CoverageBudgetInterface::class);
        $budget->expects(self::once())->method('remaining')->willReturn($remaining);
        $budget->expects(self::never())->method('spend');

        return $budget;
    }

    private function tester(CoverageDispatcherInterface $dispatcher, CoverageBudgetInterface $budget, bool $aiAvailable = true, int $queueDepth = 0): CommandTester
    {
        $queue = $this->createStub(QueueDepthServiceInterface::class);
        $queue->method('getBackgroundQueueDepth')->willReturn($queueDepth);
        $ai = $this->createStub(AiAvailabilityInterface::class);
        $ai->method('isAvailable')->willReturn($aiAvailable);

        return new CommandTester(new CompareCoverageCommand($dispatcher, $budget, $queue, $ai));
    }
}
