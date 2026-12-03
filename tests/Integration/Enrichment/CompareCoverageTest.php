<?php

declare(strict_types=1);

namespace App\Tests\Integration\Enrichment;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepository;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Enrichment\Command\CompareCoverageCommand;
use App\Enrichment\Coverage\CoverageDispatcher;
use App\Enrichment\Coverage\DailyCoverageBudget;
use App\Enrichment\Message\CompareCoverageMessage;
use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use App\Shared\Service\SettingsServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * app:compare-coverage against PostgreSQL: the selection in DQL, the mark before the jobs are queued and the daily
 * cap. The clock stands years ahead, so stories other tests leave behind are outside the 24-hour window.
 */
#[CoversClass(CompareCoverageCommand::class)]
#[CoversClass(CoverageDispatcher::class)]
#[CoversClass(DailyCoverageBudget::class)]
#[CoversClass(StoryClusterRepository::class)]
final class CompareCoverageTest extends KernelTestCase
{
    private const string NOW = '2031-06-01 12:00:00';

    private EntityManagerInterface $em;

    private StoryClusterRepositoryInterface $stories;

    private MockClock $clock;

    private ArrayAdapter $cache;

    /**
     * Each queued job: the story id and its coverage_requested_at as the database had it at that moment
     *
     * @var list<array{int, string|null}>
     */
    private array $queued = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->stories = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $this->clock = new MockClock(self::NOW);
        $this->cache = new ArrayAdapter();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testWithoutAnApiKeyNoJobIsQueued(): void
    {
        $story = $this->story(sources: 4);

        $this->compare(aiAvailable: false);

        self::assertSame([], $this->queued);
        self::assertNull($this->requestedAt($story));
    }

    public function testTheStoriesAreMarkedBeforeTheirJobsAreQueued(): void
    {
        $story = $this->story(sources: 3);

        $this->compare();

        self::assertSame([[(int) $story->getId(), '2031-06-01 12:00:00']], $this->queued);
    }

    public function testOnlyStoriesWithThreeSourcesSeenInTheLastDayAreQueued(): void
    {
        $large = $this->story(sources: 5);
        $this->story(sources: 2);
        $this->story(sources: 4, lastSeen: '-25 hours');
        $recent = $this->story(sources: 3, lastSeen: '-23 hours');

        $this->compare(limit: 10);

        self::assertSame([(int) $large->getId(), (int) $recent->getId()], $this->queuedIds());
    }

    public function testAStoryIsQueuedAgainOnlyThirtyMinutesAfterARequestWithoutText(): void
    {
        $story = $this->story(sources: 3);
        $this->compare();

        $this->clock->sleep(29 * 60);
        $this->compare();
        self::assertCount(1, $this->queuedIds());

        $this->clock->sleep(2 * 60);
        $this->compare();
        self::assertCount(2, $this->queuedIds());
        self::assertSame('2031-06-01 12:31:00', $this->requestedAt($story));
    }

    public function testATextIsWrittenAgainOnlyAfterTwoMoreSourcesAndAtMostThreeTimes(): void
    {
        $story = $this->story(sources: 3);
        $story->storeCoverage([
            'overview' => 'First',
        ], 3);
        $this->update($story, sources: 4);

        $this->compare();
        self::assertSame([], $this->queued);

        $this->update($story, sources: 5);
        $this->compare();
        self::assertSame([(int) $story->getId()], $this->queuedIds());

        $this->queued = [];
        $story->storeCoverage([
            'overview' => 'Second',
        ], 5);
        $story->storeCoverage([
            'overview' => 'Third',
        ], 5);
        $this->update($story, sources: 9);
        $this->clock->sleep(3600);
        $this->compare();
        self::assertSame(3, $story->getCoverageRuns());
        self::assertSame([], $this->queued);
    }

    public function testTheDailyCapHoldsAcrossRunsAndCountsEveryJob(): void
    {
        $first = $this->story(sources: 6);
        $second = $this->story(sources: 5);
        $third = $this->story(sources: 4);

        $this->compare(limit: 10, dailyLimit: 3);
        self::assertSame([(int) $first->getId(), (int) $second->getId(), (int) $third->getId()], $this->queuedIds());

        // Each job failed; 30 minutes later the stories are due again, but the day's three jobs are spent
        $this->clock->sleep(31 * 60);
        $tester = $this->compare(limit: 10, dailyLimit: 3);
        self::assertCount(3, $this->queuedIds());
        self::assertStringContainsString('daily limit', $tester->getDisplay());

        // A new day has a new cap
        $this->clock->modify('2031-06-02 00:05:00');
        $this->compare(limit: 10, dailyLimit: 3);
        self::assertCount(6, $this->queuedIds());
    }

    public function testNeverRequestedStoriesComeFirstThenTheLargest(): void
    {
        $requested = $this->story(sources: 9);
        $this->stories->markCoverageRequested([(int) $requested->getId()], new \DateTimeImmutable('2031-06-01 10:00:00'));
        $small = $this->story(sources: 3);
        $large = $this->story(sources: 4);

        self::assertSame(
            [(int) $large->getId(), (int) $small->getId(), (int) $requested->getId()],
            $this->stories->findCoverageCandidates(CoverageCriteria::at($this->clock->now()), 10),
        );
        self::assertSame([], $this->stories->findCoverageCandidates(CoverageCriteria::at($this->clock->now()), 0));
    }

    private function compare(int $limit = 3, int $dailyLimit = 40, bool $aiAvailable = true): CommandTester
    {
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getCoverageDailyLimit')->willReturn($dailyLimit);
        $budget = new DailyCoverageBudget($this->cache, $this->clock, $settings);
        $ai = $this->createStub(AiAvailabilityInterface::class);
        $ai->method('isAvailable')->willReturn($aiAvailable);
        $command = new CompareCoverageCommand(
            new CoverageDispatcher($this->stories, $this->bus(), $budget, $this->clock),
            $budget,
            $this->createStub(QueueDepthServiceInterface::class),
            $ai,
        );

        $tester = new CommandTester($command);
        $tester->execute([
            '--limit' => (string) $limit,
        ]);

        return $tester;
    }

    /**
     * The ids of the jobs queued so far; every compare() adds to them.
     *
     * @return list<int>
     *
     * @phpstan-impure
     */
    private function queuedIds(): array
    {
        return array_map(static fn (array $job): int => $job[0], $this->queued);
    }

    private function bus(): MessageBusInterface
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            self::assertInstanceOf(CompareCoverageMessage::class, $message);
            $this->queued[] = [$message->clusterId, $this->requestedAtInDatabase($message->clusterId)];

            return new Envelope($message);
        });

        return $bus;
    }

    private function story(int $sources, string $lastSeen = '-1 hour'): StoryCluster
    {
        $seen = new \DateTimeImmutable(self::NOW)->modify($lastSeen);
        $story = new StoryCluster($seen->modify('-1 hour'), $seen);
        $story->updateCounts($sources, $sources);
        $this->stories->save($story);

        return $story;
    }

    private function update(StoryCluster $story, int $sources): void
    {
        $story->updateCounts($sources, $sources);
        $this->em->flush();
    }

    private function requestedAt(StoryCluster $story): ?string
    {
        return $this->requestedAtInDatabase((int) $story->getId());
    }

    private function requestedAtInDatabase(int $id): ?string
    {
        $connection = $this->em->getConnection();
        $value = $connection->fetchOne('SELECT coverage_requested_at FROM story_cluster WHERE id = ?', [$id]);

        return \is_string($value) ? $value : null;
    }
}
