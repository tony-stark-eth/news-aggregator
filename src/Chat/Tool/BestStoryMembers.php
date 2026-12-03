<?php

declare(strict_types=1);

namespace App\Chat\Tool;

use App\Article\Entity\Article;

/**
 * Keeps the best-scoring article per story, so the chat context is not filled with copies of one event from several
 * sources. Articles without a story are kept as they are.
 */
final readonly class BestStoryMembers
{
    /**
     * @param list<Article>      $articles
     * @param array<int, float>  $scores   article id => search score
     *
     * @return list<Article> at most $limit articles, best first
     */
    public static function pick(array $articles, array $scores, int $limit): array
    {
        $score = static fn (Article $article): float => $scores[(int) $article->getId()] ?? 0.0;
        usort($articles, static fn (Article $a, Article $b): int => $score($b) <=> $score($a));

        $stories = [];
        $kept = [];
        foreach ($articles as $article) {
            $storyId = $article->getCluster()?->getId();
            if ($storyId !== null) {
                if (isset($stories[$storyId])) {
                    continue;
                }

                $stories[$storyId] = true;
            }

            $kept[] = $article;
        }

        return \array_slice($kept, 0, $limit);
    }
}
