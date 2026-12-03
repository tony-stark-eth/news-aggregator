<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Command;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryClustererInterface;
use App\Article\Cluster\StoryClusterRefinerInterface;
use App\Article\Cluster\StoryRefinement;
use App\Article\Command\ClusterArticlesCommand;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Chat\Service\EmbeddingServiceInterface;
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
#[UsesClass(StoryCluster::class)]
#[UsesClass(StoryRefinement::class)]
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
        $story = new StoryCluster(new \DateTimeImmutable('2026-12-02 10:00:00'), new \DateTimeImmutable('2026-12-03 10:00:00'));
        $repository->expects(self::once())->method('findById')->with(9)->willReturn($story);
        $repository->expects(self::once())->method('relift')->with($story)
            ->willReturnCallback(static fn (StoryCluster $cluster) => $cluster->liftTo(new \DateTimeImmutable('2026-12-03 10:00:00')));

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

        $tester = new CommandTester($this->command($repository, $clusterer, new MockClock('2026-12-03 12:00:00')));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame([2, 3, 1], $seen);
        self::assertStringContainsString('3 articles checked, 1 joined a story. 1 stories in that time, 1 lifted by a new source.', $this->display($tester));
    }

    public function testTakesHours(): void
    {
        $repository = $this->createMock(StoryClusterRepositoryInterface::class);
        $repository->expects(self::once())->method('findStoryArticles')
            ->with(self::equalTo(new \DateTimeImmutable('2026-12-01 12:00:00')))
            ->willReturn([]);

        $tester = new CommandTester($this->command($repository, $this->createStub(StoryClustererInterface::class), new MockClock('2026-12-03 12:00:00')));

        self::assertSame(Command::SUCCESS, $tester->execute([
            '--since' => '48h',
        ]));
        self::assertStringContainsString('0 articles checked, 0 joined a story. 0 stories', $tester->getDisplay());
    }

    public function testCountsTheLiftedStoriesAndSkipsGoneOnes(): void
    {
        $articles = [$this->article(1, '2026-12-02 10:00:00', 4), $this->article(2, '2026-12-02 11:00:00', 5), $this->article(3, '2026-12-02 12:00:00', 6)];
        $repository = $this->createMock(StoryClusterRepositoryInterface::class);
        $repository->method('findStoryArticles')->willReturn($articles);
        $lifted = new StoryCluster(new \DateTimeImmutable('2026-12-02 10:00:00'), new \DateTimeImmutable('2026-12-02 10:00:00'));
        $unlifted = new StoryCluster(new \DateTimeImmutable('2026-12-02 11:00:00'), new \DateTimeImmutable('2026-12-02 11:00:00'));
        $repository->expects(self::exactly(3))->method('findById')
            ->willReturnCallback(static fn (int $id): ?StoryCluster => [
                4 => $lifted,
                5 => $unlifted,
            ][$id] ?? null);
        $repository->expects(self::exactly(2))->method('relift')
            ->willReturnCallback(static fn (StoryCluster $story) => $story === $lifted ? $story->liftTo(new \DateTimeImmutable('2026-12-02 12:00:00')) : null);
        $clusterer = $this->createStub(StoryClustererInterface::class);
        $clusterer->method('cluster')->willReturnCallback(static function (StoryArticle $article, StoryCandidateSet $candidates): ?int {
            $candidates->assign([$article->id], (int) $article->clusterId);

            return $article->clusterId;
        });

        $tester = new CommandTester($this->command($repository, $clusterer, new MockClock('2026-12-03 12:00:00')));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('3 articles checked, 0 joined a story. 3 stories in that time, 1 lifted by a new source.', $this->display($tester));
    }

    public function testRefinesEveryArticleOldestFirstWithTheConfiguredModelAndCountsTheChanges(): void
    {
        $repository = $this->createStub(StoryClusterRepositoryInterface::class);
        $repository->method('findStoryArticles')->willReturn([
            $this->article(1, '2026-12-03 10:00:00'),
            $this->article(2, '2026-12-01 10:00:00'),
            $this->article(3, '2026-12-02 10:00:00'),
        ]);
        $clusterer = $this->createStub(StoryClustererInterface::class);
        $clusterer->method('cluster')->willReturn(null);
        $refined = [];
        $refiner = $this->createMock(StoryClusterRefinerInterface::class);
        $refiner->expects(self::exactly(3))->method('refine')
            ->willReturnCallback(static function (int $articleId, string $model) use (&$refined): StoryRefinement {
                $refined[] = $articleId . ' ' . $model;

                return match ($articleId) {
                    2 => new StoryRefinement(joined: true),
                    3 => new StoryRefinement(detached: true, joined: true),
                    default => new StoryRefinement(),
                };
            });

        $tester = new CommandTester(new ClusterArticlesCommand($repository, $clusterer, new MockClock('2026-12-03 12:00:00'), $refiner, $this->embeddings('embed-model')));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(['2 embed-model', '3 embed-model', '1 embed-model'], $refined);
        self::assertStringContainsString('Embeddings (embed-model): 2 joined a story, 1 left one.', $this->display($tester));
    }

    public function testSaysWhenNoEmbeddingModelIsConfigured(): void
    {
        $repository = $this->createStub(StoryClusterRepositoryInterface::class);
        $repository->method('findStoryArticles')->willReturn([]);

        $tester = new CommandTester($this->command($repository, $this->createStub(StoryClustererInterface::class), new MockClock(), ''));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Embeddings (no model): 0 joined a story, 0 left one.', $this->display($tester));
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

        $tester = new CommandTester($this->command($repository, $this->createStub(StoryClustererInterface::class), new MockClock()));

        self::assertSame(Command::INVALID, $tester->execute([
            '--since' => $since,
        ]));
        self::assertStringContainsString('--since takes a number of days or hours', $tester->getDisplay());
    }

    private function command(StoryClusterRepositoryInterface $repository, StoryClustererInterface $clusterer, MockClock $clock, string $model = 'embed-model'): ClusterArticlesCommand
    {
        $refiner = $this->createStub(StoryClusterRefinerInterface::class);
        $refiner->method('refine')->willReturn(new StoryRefinement());

        return new ClusterArticlesCommand($repository, $clusterer, $clock, $refiner, $this->embeddings($model));
    }

    private function embeddings(string $model): EmbeddingServiceInterface
    {
        $embeddings = $this->createStub(EmbeddingServiceInterface::class);
        $embeddings->method('getModel')->willReturn($model);

        return $embeddings;
    }

    /**
     * The output without SymfonyStyle's line breaks.
     */
    private function display(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    private function article(int $id, string $seenAt, ?int $clusterId = null): StoryArticle
    {
        return new StoryArticle($id, $id, 'title', [], null, new \DateTimeImmutable($seenAt), $clusterId);
    }
}
