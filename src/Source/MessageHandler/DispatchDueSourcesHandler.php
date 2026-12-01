<?php

declare(strict_types=1);

namespace App\Source\MessageHandler;

use App\Shared\Service\SettingsServiceInterface;
use App\Source\Entity\Source;
use App\Source\Message\DispatchDueSourcesMessage;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\SourceFetchDispatcherInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reads the sources, their intervals and the default interval at every run, so new, disabled
 * and deleted sources and changed intervals count from the next minute on (#274).
 */
#[AsMessageHandler]
final readonly class DispatchDueSourcesHandler
{
    public function __construct(
        private SourceRepositoryInterface $sourceRepository,
        private SettingsServiceInterface $settingsService,
        private SourceFetchDispatcherInterface $fetchDispatcher,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DispatchDueSourcesMessage $message): void
    {
        $now = $this->clock->now();
        $defaultIntervalMinutes = $this->settingsService->getFetchDefaultInterval();

        $due = array_filter(
            $this->sourceRepository->findEnabled(),
            static fn (Source $source): bool => $source->isFetchDue($now, $defaultIntervalMinutes),
        );

        $queued = $this->fetchDispatcher->dispatch($due);
        if ($queued > 0) {
            $this->logger->info('Queued fetches of {count} due sources', [
                'count' => $queued,
            ]);
        }
    }
}
