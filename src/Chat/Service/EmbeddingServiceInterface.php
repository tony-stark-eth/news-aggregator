<?php

declare(strict_types=1);

namespace App\Chat\Service;

interface EmbeddingServiceInterface
{
    /**
     * Generate an embedding vector for the given text with the configured model.
     *
     * @return list<float>|null The embedding vector, or null on failure
     */
    public function embed(string $text): ?array;

    /**
     * The configured embedding model. Vectors of different models are not
     * comparable, so stored vectors and searches must use the same model.
     */
    public function getModel(): string;
}
