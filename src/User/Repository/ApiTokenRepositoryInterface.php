<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\User\Entity\ApiToken;
use App\User\Entity\User;

interface ApiTokenRepositoryInterface
{
    /**
     * Newest first.
     *
     * @return list<ApiToken>
     */
    public function findByUser(User $user): array;

    public function findOneByIdAndUser(int $id, User $user): ?ApiToken;

    public function findOneByToken(#[\SensitiveParameter] string $token): ?ApiToken;

    public function save(ApiToken $apiToken, bool $flush = false): void;

    public function remove(ApiToken $apiToken, bool $flush = false): void;
}
