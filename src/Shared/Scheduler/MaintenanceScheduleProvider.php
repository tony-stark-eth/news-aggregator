<?php

declare(strict_types=1);

namespace App\Shared\Scheduler;

use App\Shared\AI\Service\AiAvailabilityInterface;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

#[AsSchedule('maintenance')]
final readonly class MaintenanceScheduleProvider implements ScheduleProviderInterface
{
    public const string EMBED_BACKFILL = 'app:embed-articles --limit=10 --max-queue-depth=10';

    public const string SENTIMENT_BACKFILL = 'app:backfill-sentiment --limit=100 --max-queue-depth=100';

    public const string PROCESS_DIGESTS = 'app:process-digests';

    public const string COMPARE_COVERAGE = 'app:compare-coverage --limit=3 --max-queue-depth=20';

    public function __construct(
        #[Autowire(service: 'scheduler_state.cache')]
        private CacheInterface $stateCache,
        private AiAvailabilityInterface $aiAvailability,
        #[Autowire('%env(bool:SEARCH_REINDEX_DAILY)%')]
        private bool $dailyReindex = true,
    ) {
    }

    public function getSchedule(): Schedule
    {
        // The workers restart every hour. Without stored state every interval would start
        // counting again at each restart, and a daily task would never come due.
        $schedule = new Schedule()
            ->stateful($this->stateCache)
            ->processOnlyLastMissedRun(true);

        // Cleanup first, so the reindex that follows works on what is left
        $schedule->add(
            RecurringMessage::every('1 day', new RunCommandMessage('app:cleanup')),
        );

        // The Doctrine listener and app:cleanup keep the index current; the full reindex is a safety net that the
        // standalone app (desktop/standalone, WebAssembly) cannot afford every day
        if ($this->dailyReindex) {
            $schedule->add(
                RecurringMessage::every('1 day', new RunCommandMessage('app:search-reindex')),
            );
        }

        // Backfills as a trickle: a few jobs every two minutes, only while the background queue
        // has room, so live embeddings come first and the free embedding model is not rate
        // limited. On the free tier a full re-embed of ~17,000 articles takes about two days (#253).
        // Without an API key every embedding fails, so the backfill would only wake the worker
        if ($this->aiAvailability->isAvailable()) {
            $schedule->add(
                RecurringMessage::every('2 minutes', new RunCommandMessage(self::EMBED_BACKFILL)),
            );
            // AI coverage comparisons of stories with 3+ sources, within COVERAGE_DAILY_LIMIT (package 15 step 5)
            $schedule->add(
                RecurringMessage::every('10 minutes', new RunCommandMessage(self::COMPARE_COVERAGE)),
            );
        }

        $schedule->add(
            RecurringMessage::every('2 minutes', new RunCommandMessage(self::SENTIMENT_BACKFILL)),
        );

        // Each digest config has its own cron schedule; the command dispatches the due ones (#286)
        $schedule->add(
            RecurringMessage::every('5 minutes', new RunCommandMessage(self::PROCESS_DIGESTS)),
        );

        return $schedule;
    }
}
