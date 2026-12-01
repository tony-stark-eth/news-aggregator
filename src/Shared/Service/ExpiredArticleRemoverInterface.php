<?php

declare(strict_types=1);

namespace App\Shared\Service;

interface ExpiredArticleRemoverInterface
{
    /**
     * Removes articles fetched before the cutoff, except those a user has bookmarked.
     *
     * @return int number of articles removed
     */
    public function removeFetchedBefore(\DateTimeImmutable $cutoff): int;
}
