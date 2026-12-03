<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\Article\Entity\Article;
use App\User\Entity\User;
use App\User\Entity\UserArticleRead;

interface UserArticleReadRepositoryInterface
{
    public function findByUserAndArticle(User $user, Article $article): ?UserArticleRead;

    /**
     * @param list<int> $articleIds
     *
     * @return array<int, true>
     */
    public function findReadArticleIdsForUser(User $user, array $articleIds): array;

    public function save(UserArticleRead $read, bool $flush = false): void;

    public function remove(UserArticleRead $read, bool $flush = false): void;

    /**
     * Count unread stories per category for a user (a story with several unread members counts once), without the
     * articles the mute rules of the user hide.
     *
     * @return array{total: int, categories: array<string, int>}
     */
    public function countUnreadByCategory(User $user): array;

    /**
     * Marks every article the user has not read as read at the given time, in one statement.
     *
     * @return int the number of articles marked
     */
    public function markAllReadForUser(User $user, \DateTimeImmutable $readAt): int;

    public function flush(): void;
}
