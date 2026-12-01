<?php

declare(strict_types=1);

namespace App\Chat\Service;

/**
 * Pauses requests to an embedding model after repeated consecutive failures,
 * so a dead model is not requested for every single article.
 */
interface EmbeddingBreakerInterface
{
    public function isPaused(string $model): bool;

    public function recordFailure(string $model): void;

    public function recordSuccess(string $model): void;
}
