<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class SourceFetchDispatcher implements SourceFetchDispatcherInterface
{
    public function __construct(
        private SourceRepositoryInterface $sourceRepository,
        private MessageBusInterface $messageBus,
        private ClockInterface $clock,
    ) {
    }

    public function dispatch(iterable $sources): int
    {
        $now = $this->clock->now();
        $ids = [];
        foreach ($sources as $source) {
            $id = $source->getId();
            if ($id === null) {
                continue;
            }

            $source->markFetchRequested($now);
            $ids[] = $id;
        }

        if ($ids === []) {
            return 0;
        }

        // Stored before the messages go out, so a worker never sees a queued source as due
        $this->sourceRepository->flush();

        foreach ($ids as $id) {
            $this->messageBus->dispatch(new FetchSourceMessage($id));
        }

        return \count($ids);
    }
}
