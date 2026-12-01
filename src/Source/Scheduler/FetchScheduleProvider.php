<?php

declare(strict_types=1);

namespace App\Source\Scheduler;

use App\Shared\Service\SettingsServiceInterface;
use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

#[AsSchedule('fetch')]
final class FetchScheduleProvider implements ScheduleProviderInterface
{
    public function __construct(
        private readonly SourceRepositoryInterface $sourceRepository,
        private readonly SettingsServiceInterface $settingsService,
        #[Autowire(service: 'scheduler_state.cache')]
        private readonly CacheInterface $stateCache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        // The workers restart every hour. Without stored state every interval would start
        // counting again at each restart, and a source fetched hourly would never come due.
        $schedule = new Schedule()
            ->stateful($this->stateCache)
            ->processOnlyLastMissedRun(true);
        $defaultIntervalMinutes = $this->settingsService->getFetchDefaultInterval();

        $sources = $this->sourceRepository->findEnabled();

        foreach ($sources as $source) {
            $id = $source->getId();
            if ($id === null) {
                continue;
            }

            $intervalMinutes = $source->getFetchIntervalMinutes()
                ?? $source->getCategory()->getFetchIntervalMinutes()
                ?? $defaultIntervalMinutes;

            $schedule->add(
                RecurringMessage::every(sprintf('%d minutes', $intervalMinutes), new FetchSourceMessage($id)),
            );
        }

        return $schedule;
    }
}
