<?php

declare(strict_types=1);

namespace App\Digest\Repository;

use App\Digest\Entity\DigestLog;
use App\User\Entity\User;

interface DigestLogRepositoryInterface
{
    public function findById(int $id): ?DigestLog;

    /**
     * @return list<DigestLog>
     */
    public function findRecent(int $limit, ?bool $deliverySuccess = null): array;

    /**
     * Digests of the user's digest configurations, newest first.
     *
     * @return list<DigestLog>
     */
    public function findRecentForUser(User $user, int $limit): array;

    public function save(DigestLog $log, bool $flush = false): void;

    public function flush(): void;
}
