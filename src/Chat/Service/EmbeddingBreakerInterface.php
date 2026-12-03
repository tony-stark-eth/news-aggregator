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

    /**
     * A success also forgets a recorded dimension mismatch.
     */
    public function recordSuccess(string $model): void;

    /**
     * Remembers that the model returned vectors of another size than the article.embedding column stores, until the
     * model succeeds again; the pipeline page shows it.
     */
    public function recordDimensionMismatch(string $model, int $dimensions): void;

    /**
     * Dimensions of the model's last vector that did not fit the column, null when none is recorded
     */
    public function dimensionMismatch(string $model): ?int;
}
