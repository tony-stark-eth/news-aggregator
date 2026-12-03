<?php

declare(strict_types=1);

namespace App\Shared\AI\Service;

use App\Shared\AI\Entity\ModelCall;
use App\Shared\AI\Repository\ModelCallRepositoryInterface;
use App\Shared\AI\ValueObject\ModelCallStats;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class ModelCallRecorder implements ModelCallRecorderInterface
{
    public function __construct(
        private ModelCallRepositoryInterface $repository,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function record(string $model, int $durationMs, bool $succeeded): void
    {
        try {
            $this->repository->add(new ModelCall($model, max(0, $durationMs), $succeeded, $this->clock->now()));
        } catch (\Throwable $e) {
            // Statistics must never fail the AI call they describe
            $this->logger->warning('Could not record the AI call of {model}: {error}', [
                'model' => $model,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function statsForLastHours(int $hours): array
    {
        return ModelCallStats::fromCalls(
            $this->repository->findSince($this->clock->now()->modify(\sprintf('-%d hours', $hours))),
        );
    }
}
