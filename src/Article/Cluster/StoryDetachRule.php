<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * When a member leaves its story (step 4 of docs/todo/package-15-story-clusters.md): its vector resembles neither the
 * story's first member (below LEAD_SIMILARITY) nor any other member with a vector (each below MEMBER_SIMILARITY), so
 * the title rules matched it by accident. A member with the same fingerprint as another one stays, and without a vector
 * of the first member nothing is decided: unknown is not dissimilar. Calibrated on the dev data of 2026-12-03
 * (nemotron-3.5-embed-1b): real coverage reaches down to 0.44 against the other article and a false title match sat at
 * 0.49, so the two overlap and the rule only takes clear misfits.
 */
final class StoryDetachRule
{
    public const float LEAD_SIMILARITY = 0.4;

    public const float MEMBER_SIMILARITY = 0.45;

    /**
     * @param list<StoryVectorArticle> $members the story's members, lowest id first; $article among them or not
     */
    public static function applies(StoryVectorArticle $article, array $members): bool
    {
        $others = array_values(array_filter($members, static fn (StoryVectorArticle $member): bool => $member->id !== $article->id));
        if ($others === [] || self::sharesFingerprint($article, $others)) {
            return false;
        }

        $leadSimilarity = $article->similarity(array_shift($others));
        if ($leadSimilarity === null || $leadSimilarity >= self::LEAD_SIMILARITY) {
            return false;
        }

        return array_all($others, static fn (StoryVectorArticle $other): bool => ($article->similarity($other) ?? 0.0) < self::MEMBER_SIMILARITY);
    }

    /**
     * @param list<StoryVectorArticle> $others
     */
    private static function sharesFingerprint(StoryVectorArticle $article, array $others): bool
    {
        return array_any($others, static fn (StoryVectorArticle $other): bool => $article->sharesFingerprintWith($other));
    }
}
