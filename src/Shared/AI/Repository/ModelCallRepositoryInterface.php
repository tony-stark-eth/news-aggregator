<?php

declare(strict_types=1);

namespace App\Shared\AI\Repository;

use App\Shared\AI\Entity\ModelCall;

interface ModelCallRepositoryInterface
{
    /**
     * Stores the call at once, without flushing the entity manager
     */
    public function add(ModelCall $call): void;

    /**
     * @return list<array{model: string, durationMs: int, succeeded: bool}>
     */
    public function findSince(\DateTimeImmutable $since): array;

    /**
     * @return int number of deleted calls
     */
    public function deleteBefore(\DateTimeImmutable $cutoff): int;
}
