<?php

declare(strict_types=1);

namespace App\Source\Scheduler;

use App\Source\Message\DispatchDueSourcesMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * One message every minute that queues the fetches of the sources that are due. The schedule
 * does not depend on the sources: a schedule is built once per worker process, so one message
 * per source would miss every source and interval changed after the worker started (#274).
 */
#[AsSchedule('fetch')]
final readonly class FetchScheduleProvider implements ScheduleProviderInterface
{
    public function __construct(
        #[Autowire(service: 'scheduler_state.cache')]
        private CacheInterface $stateCache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        // The workers restart every hour; with stored state a restart does not skip a minute
        return new Schedule()
            ->stateful($this->stateCache)
            ->processOnlyLastMissedRun(true)
            ->add(RecurringMessage::every('1 minute', new DispatchDueSourcesMessage()));
    }
}
