<?php

declare(strict_types=1);

namespace App\Shared\AI\Service;

use App\Shared\AI\ValueObject\ModelCallStats;

/**
 * Records how long each completion call of the failover chain takes, per model (package 9 step 5)
 */
interface ModelCallRecorderInterface
{
    public function record(string $model, int $durationMs, bool $succeeded): void;

    /**
     * @param positive-int $hours
     *
     * @return list<ModelCallStats>
     */
    public function statsForLastHours(int $hours): array;
}
