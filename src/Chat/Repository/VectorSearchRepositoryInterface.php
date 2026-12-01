<?php

declare(strict_types=1);

namespace App\Chat\Repository;

interface VectorSearchRepositoryInterface
{
    /**
     * Find articles by cosine similarity to the given embedding vector.
     * Only vectors of the given model are compared, vectors of other models are not comparable.
     *
     * @param list<float> $queryVector
     *
     * @return list<array{id: int, similarity: float}>
     */
    public function findBySimilarity(array $queryVector, string $model, int $limit, ?\DateTimeImmutable $since = null): array;
}
