<?php

declare(strict_types=1);

namespace App\ReaderApi\Repository;

use App\Article\Entity\Article;
use App\ReaderApi\ValueObject\ReadBefore;
use App\User\Entity\User;

/**
 * The articles a reader app syncs: the token user's view, without the articles their mute rules hide.
 */
interface ReaderArticleRepositoryInterface
{
    /**
     * Articles with an id greater than $sinceId, lowest id first.
     *
     * @return list<Article>
     */
    public function findAfter(User $user, int $sinceId, int $limit): array;

    /**
     * Articles with an id smaller than $maxId (0: the newest), highest id first.
     *
     * @return list<Article>
     */
    public function findBefore(User $user, int $maxId, int $limit): array;

    public function countVisible(User $user): int;

    /**
     * @return list<int> ascending
     */
    public function findUnreadIds(User $user): array;

    /**
     * @return list<int> the bookmarked articles, ascending
     */
    public function findSavedIds(User $user): array;

    /**
     * Marks the articles of $scope as read in one statement (mute rules do not matter here, like "Mark all read").
     *
     * @return int the number of articles marked
     */
    public function markReadBefore(User $user, ReadBefore $scope, \DateTimeImmutable $readAt): int;
}
