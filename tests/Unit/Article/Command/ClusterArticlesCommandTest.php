<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Command;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryClustererInterface;
use App\Article\Command\ClusterArticlesCommand;
use App\Article\Repository\StoryClusterRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ClusterArticlesCommand::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryCandidateSet::class)]
final class ClusterArticlesCommandTest extends TestCase
{
    public function testRunsTheRulesOverStoredArticlesOldestFirst(): void
    {
        $newest = $this->article(1, '2026-12-03 10:00:00');
        $oldest = $this->article(2, '2026-12-01 10:00:00');
        $clustered = $this->article(3, '2026-12-02 10:00:00', clusterId: 9);
        $repository = $this->createMock(StoryClusterRepositoryInterface::class);
        $repository->expects(self::once())->method('findStoryArticles')
            ->with(self::equalTo(new \DateTimeImmutable('2026-11-26 12:00:00')), 100_000)
            ->willReturn([$newest, $oldest, $clustered]);

        $seen = [];
        $clusterer = $this->createMock(StoryClustererInterface::class);
        $clusterer->expects(self::exactly(3))->method('cluster')
            ->willReturnCallback(static function (StoryArticle $article, StoryCandidateSet $candidates) use (&$seen): ?int {
                $seen[] = $article->id;
                $clusterId = match ($article->id) {
                    2 => null,
                    3 => 9,
                    default => 9,
                };
                if ($clusterId !== null) {
                    $candidates->assign([$article->id], $clusterId);
                }

                return $clusterId;
            });

        $tester = new CommandTester(new ClusterArticlesCommand($repository, $clusterer, new MockClock('2026-12-03 12:00:00')));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame([2, 3, 1], $seen);
        self::assertStringContainsString('3 articles checked, 1 joined a story. 1 stories in that time.', $tester->getDisplay());
    }

    public function testTakesHours(): void
    {
        $repository = $this->createMock(StoryClusterRepositoryInterface::class);
        $repository->expects(self::once())->method('findStoryArticles')
            ->with(self::equalTo(new \DateTimeImmutable('2026-12-01 12:00:00')))
            ->willReturn([]);

        $tester = new CommandTester(new ClusterArticlesCommand($repository, $this->createStub(StoryClustererInterface::class), new MockClock('2026-12-03 12:00:00')));

        self::assertSame(Command::SUCCESS, $tester->execute([
            '--since' => '48h',
        ]));
        self::assertStringContainsString('0 articles checked, 0 joined a story. 0 stories', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSince(): iterable
    {
        yield 'no unit' => ['7'];
        yield 'weeks' => ['1w'];
        yield 'text around' => ['x7d'];
        yield 'trailing text' => ['7dx'];
    }

    #[DataProvider('invalidSince')]
    public function testRejectsOtherDurations(string $since): void
    {
        $repository = $this->createMock(StoryClusterRepositoryInterface::class);
        $repository->expects(self::never())->method('findStoryArticles');

        $tester = new CommandTester(new ClusterArticlesCommand($repository, $this->createStub(StoryClustererInterface::class), new MockClock()));

        self::assertSame(Command::INVALID, $tester->execute([
            '--since' => $since,
        ]));
        self::assertStringContainsString('--since takes a number of days or hours', $tester->getDisplay());
    }

    private function article(int $id, string $seenAt, ?int $clusterId = null): StoryArticle
    {
        return new StoryArticle($id, $id, 'title', [], null, new \DateTimeImmutable($seenAt), $clusterId);
    }
}
