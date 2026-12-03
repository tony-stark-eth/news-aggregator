<?php

declare(strict_types=1);

namespace App\Shared\AI\Platform;

/**
 * Remembers which models (or groups of models) answered with a rate limit, so the failover chain skips them
 * until the limit has passed instead of spending a request on a known 429.
 */
interface ModelCooldownInterface
{
    public function isCoolingDown(string $key): bool;

    /**
     * @param positive-int $seconds
     */
    public function coolDown(string $key, int $seconds): void;
}
