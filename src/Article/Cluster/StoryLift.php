<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * When a story's card moves up in the newest-first list (owner decision 2026-12-03, docs/todo/package-15-story-clusters.md):
 * a member lifts the story when its source has no earlier member in it and it was reported within LIFT_WINDOW_HOURS
 * of the story's first report. The story is lifted to the latest such member. Members count in the order they joined
 * (id); further articles of a source already in the story and later joins do not lift it.
 */
final class StoryLift
{
    public const int LIFT_WINDOW_HOURS = 24;

    /**
     * @param list<StoryArticle> $members
     */
    public static function liftedAt(\DateTimeImmutable $firstSeenAt, array $members): ?\DateTimeImmutable
    {
        $lifts = self::lifts($firstSeenAt, $members);

        return $lifts === [] ? null : max($lifts);
    }

    /**
     * Whether $articleId is the member the story is lifted to.
     *
     * @param list<StoryArticle> $members
     */
    public static function isLiftedBy(int $articleId, \DateTimeImmutable $firstSeenAt, array $members): bool
    {
        $lifts = self::lifts($firstSeenAt, $members);

        return isset($lifts[$articleId]) && $lifts[$articleId] >= max($lifts);
    }

    /**
     * @param list<StoryArticle> $members
     *
     * @return array<int, \DateTimeImmutable> the report time of each member that lifted the story, by article id
     */
    private static function lifts(\DateTimeImmutable $firstSeenAt, array $members): array
    {
        usort($members, static fn (StoryArticle $a, StoryArticle $b): int => $a->id <=> $b->id);
        $latest = $firstSeenAt->modify(\sprintf('+%d hours', self::LIFT_WINDOW_HOURS));
        $sources = [];
        $lifts = [];
        foreach ($members as $member) {
            if ($sources !== [] && ! \in_array($member->sourceId, $sources, true) && $member->seenAt <= $latest) {
                $lifts[$member->id] = $member->seenAt;
            }

            $sources[] = $member->sourceId;
        }

        return $lifts;
    }
}
