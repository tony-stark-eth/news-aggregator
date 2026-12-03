<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Scheduler;

use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Shared\Scheduler\MaintenanceScheduleProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;

#[CoversClass(MaintenanceScheduleProvider::class)]
final class MaintenanceScheduleProviderTest extends TestCase
{
    public function testScheduleRunsCleanupBeforeReindexTheBackfillsAndTheDigests(): void
    {
        $schedule = $this->provider(new ArrayAdapter())->getSchedule();

        self::assertSame(
            [
                'app:cleanup',
                'app:search-reindex',
                'app:embed-articles --limit=10 --max-queue-depth=10',
                'app:compare-coverage --limit=3 --max-queue-depth=20',
                'app:backfill-sentiment --limit=100 --max-queue-depth=100',
                'app:process-digests',
            ],
            $this->extractCommandInputs($schedule->getRecurringMessages()),
        );
    }

    public function testCleanupAndReindexRunDailyTheBackfillsEveryTwoMinutesTheCoverageEveryTenTheDigestsEveryFive(): void
    {
        $schedule = $this->provider(new ArrayAdapter())->getSchedule();

        self::assertSame(
            ['every 1 day', 'every 1 day', 'every 2 minutes', 'every 10 minutes', 'every 2 minutes', 'every 5 minutes'],
            array_values(array_map(
                static fn (RecurringMessage $recurring): string => (string) $recurring->getTrigger(),
                $schedule->getRecurringMessages(),
            )),
        );
    }

    public function testScheduleKeepsItsStateAcrossWorkerRestarts(): void
    {
        $stateCache = new ArrayAdapter();

        $schedule = $this->provider($stateCache)->getSchedule();

        self::assertSame($stateCache, $schedule->getState());
        self::assertTrue($schedule->shouldProcessOnlyLastMissedRun());
    }

    /**
     * The workers stop after an hour and start again. A schedule that only counts from the
     * start of its process never reaches a daily task (#250).
     */
    public function testDailyTasksComeDueAlthoughTheWorkerRestartsEveryHour(): void
    {
        $clock = new MockClock('2026-04-04 12:00:00');
        $stateCache = new ArrayAdapter();
        $commands = [];

        for ($hour = 0; $hour <= 25; ++$hour) {
            // A restarted worker starts with a new provider and a new generator
            $generator = new MessageGenerator($this->provider($stateCache), 'maintenance', $clock);
            foreach ($generator->getMessages() as $message) {
                // The backfills run every two minutes and are left out here
                if ($message instanceof RunCommandMessage && \in_array($message->input, ['app:cleanup', 'app:search-reindex'], true)) {
                    $commands[] = sprintf('%s %s', $clock->now()->format('d H:i'), $message->input);
                }
            }

            $clock->sleep(3600);
        }

        self::assertSame(['05 12:00 app:cleanup', '05 12:00 app:search-reindex'], $commands);
    }

    public function testStandaloneScheduleHasNoFullReindexNoEmbeddingBackfillAndNoCoverageWithoutAi(): void
    {
        $schedule = $this->provider(new ArrayAdapter(), aiAvailable: false, dailyReindex: false)->getSchedule();

        self::assertSame(
            ['app:cleanup', 'app:backfill-sentiment --limit=100 --max-queue-depth=100', 'app:process-digests'],
            $this->extractCommandInputs($schedule->getRecurringMessages()),
        );
    }

    public function testReindexStaysWithoutAiAndEmbeddingBackfillStaysWithoutReindex(): void
    {
        self::assertContains(
            'app:search-reindex',
            $this->extractCommandInputs($this->provider(new ArrayAdapter(), aiAvailable: false)->getSchedule()->getRecurringMessages()),
        );
        self::assertContains(
            MaintenanceScheduleProvider::EMBED_BACKFILL,
            $this->extractCommandInputs($this->provider(new ArrayAdapter(), dailyReindex: false)->getSchedule()->getRecurringMessages()),
        );
    }

    private function provider(ArrayAdapter $stateCache, bool $aiAvailable = true, bool $dailyReindex = true): MaintenanceScheduleProvider
    {
        $aiAvailability = $this->createStub(AiAvailabilityInterface::class);
        $aiAvailability->method('isAvailable')->willReturn($aiAvailable);

        return new MaintenanceScheduleProvider($stateCache, $aiAvailability, $dailyReindex);
    }

    /**
     * @param array<RecurringMessage> $recurringMessages
     *
     * @return list<string>
     */
    private function extractCommandInputs(array $recurringMessages): array
    {
        $context = new MessageContext(
            'test',
            'test-id',
            new PeriodicalTrigger('1 day'),
            new \DateTimeImmutable(),
        );

        $commands = [];
        foreach ($recurringMessages as $recurring) {
            foreach ($recurring->getMessages($context) as $message) {
                if ($message instanceof RunCommandMessage) {
                    $commands[] = $message->input;
                }
            }
        }

        return $commands;
    }
}
