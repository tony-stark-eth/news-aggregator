<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\User\Entity\MuteRule;
use App\User\Entity\User;

interface MuteRuleRepositoryInterface
{
    /**
     * Newest first.
     *
     * @return list<MuteRule>
     */
    public function findByUser(User $user): array;

    public function findOneByIdAndUser(int $id, User $user): ?MuteRule;

    public function save(MuteRule $rule, bool $flush = false): void;

    public function remove(MuteRule $rule, bool $flush = false): void;
}
