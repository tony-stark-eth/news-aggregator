<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\Article;

/**
 * Which card stands for a story in a list: an article without cluster, or the member with the lowest id among those
 * that pass the list's filters. A muted or read first member therefore never hides a story that other sources cover.
 * Plain DQL (NOT EXISTS, IDENTITY), so it runs on PostgreSQL and SQLite alike.
 */
final class StoryClusterCondition
{
    /**
     * The DQL condition for article alias $alias.
     */
    public static function representative(string $alias, StoryFilter $filter): string
    {
        $member = 'sm_' . $alias;
        $conditions = [
            \sprintf('IDENTITY(%s.cluster) = IDENTITY(%s.cluster)', $member, $alias),
            \sprintf('%s.id < %s.id', $member, $alias),
            ...$filter->conditions($member, $alias),
        ];

        return \sprintf(
            '(%1$s.cluster IS NULL OR NOT EXISTS (SELECT 1 FROM %2$s %3$s WHERE %4$s))',
            $alias,
            Article::class,
            $member,
            implode(' AND ', $conditions),
        );
    }
}
