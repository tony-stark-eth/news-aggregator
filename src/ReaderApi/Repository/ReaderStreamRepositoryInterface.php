<?php

declare(strict_types=1);

namespace App\ReaderApi\Repository;

use App\Article\Entity\Article;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\ReaderApi\ValueObject\ItemRef;
use App\ReaderApi\ValueObject\UnreadCount;
use App\User\Entity\User;

/**
 * Google Reader streams: the token user's articles without the ones their mute rules hide, filtered by stream,
 * `xt`/`it`, `ot`/`nt` and the continuation, newest id first (oldest first with `r=o`).
 */
interface ReaderStreamRepositoryInterface
{
    /**
     * @return list<ItemRef>
     */
    public function findItemRefs(User $user, StreamQuery $query, int $limit): array;

    /**
     * @return list<Article>
     */
    public function findArticles(User $user, StreamQuery $query, int $limit): array;

    /**
     * The user's unread articles per source; sources without any are left out.
     *
     * @return list<UnreadCount> by source id
     */
    public function countUnreadBySource(User $user): array;
}
