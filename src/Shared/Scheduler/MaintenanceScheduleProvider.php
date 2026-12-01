<?php

declare(strict_types=1);

namespace App\Shared\Scheduler;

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
    public function __construct(
        #[Autowire(service: 'scheduler_state.cache')]
        private CacheInterface $stateCache,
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

        $schedule->add(
            RecurringMessage::every('1 day', new RunCommandMessage('app:search-reindex')),
        );

        return $schedule;
    }
}
