<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\ValueObject\ArticleFingerprint;

/**
 * Decides whether two articles of different sources report the same story. The constants are tuned on
 * tests/Fixtures/Cluster/story-pairs.php, precision first (see StorySimilarityFixtureTest): a wrong merge is worse
 * than a missed one, and embeddings (step 4) add recall.
 */
final readonly class StorySimilarity
{
    public const float MIN_DICE = 0.4;

    public const int MIN_SHARED = 3;

    public const int MIN_SHARED_TITLE = 2;

    public const int MIN_SHARED_OUTSIDE_RUBRIC = 1;

    /**
     * In titles that capitalise every noun, a conflict of entities only counts when the titles share at most this
     * many of them; more shared capitalised words outweigh a few common nouns on each side.
     */
    public const int MAX_SHARED_ENTITIES_IN_CONFLICT = 2;

    /**
     * A score in (0, 1] when $a and $b report the same story, null otherwise. The same text from another source
     * (wire copy) scores 1; the same source never matches.
     */
    public function score(StoryCandidate $a, StoryCandidate $b): ?float
    {
        if ($a->article->sourceId === $b->article->sourceId) {
            return null;
        }

        return $this->compare($a, $b);
    }

    /**
     * Whether $a and $b tell the same story, whatever their sources: the test a new member passes against the first
     * member of a story.
     */
    public function related(StoryCandidate $a, StoryCandidate $b): bool
    {
        return $this->compare($a, $b) !== null;
    }

    /**
     * Dice coefficient 2|A∩B| / (|A|+|B|) of all tokens, null below MIN_DICE or when fewer than MIN_SHARED tokens
     * are shared. MIN_SHARED_TITLE of them must come from both titles, and one of those from outside a rubric: keywords
     * alone never decide, and neither does a shared rubric such as "Ukraine-Krieg:". Null as well when the titles name
     * different things (entitiesConflict()).
     */
    public function dice(StoryTokens $a, StoryTokens $b): ?float
    {
        $sharedTitle = array_intersect_key($a->title, $b->title);
        if (\count($sharedTitle) < self::MIN_SHARED_TITLE
            || \count(array_intersect_key($sharedTitle, $a->headline() + $b->headline())) < self::MIN_SHARED_OUTSIDE_RUBRIC) {
            return null;
        }

        $tokensA = $a->all();
        $tokensB = $b->all();
        $shared = \count(array_intersect_key($tokensA, $tokensB));
        if ($shared < self::MIN_SHARED || $this->entitiesConflict($a, $b)) {
            return null;
        }

        $dice = 2 * $shared / (\count($tokensA) + \count($tokensB));

        return $dice >= self::MIN_DICE ? $dice : null;
    }

    /**
     * Each title names something the other article does not mention ("Merz trifft Macron in Paris" / "… Meloni in
     * Rom", "… attack on Kyiv" / "… attack on Kharkiv"): a template headline about another event.
     */
    public function entitiesConflict(StoryTokens $a, StoryTokens $b): bool
    {
        $tokensA = $a->all();
        $tokensB = $b->all();
        if (array_diff_key($a->entities, $tokensB) === [] || array_diff_key($b->entities, $tokensA) === []) {
            return false;
        }

        if (! $a->nounsCapitalised && ! $b->nounsCapitalised) {
            return true;
        }

        $shared = max(\count(array_intersect_key($a->entities, $tokensB)), \count(array_intersect_key($b->entities, $tokensA)));

        return $shared <= self::MAX_SHARED_ENTITIES_IN_CONFLICT;
    }

    private function compare(StoryCandidate $a, StoryCandidate $b): ?float
    {
        if ($this->sameText($a->article->fingerprint, $b->article->fingerprint)) {
            return 1.0;
        }

        return $this->dice($a->tokens, $b->tokens);
    }

    private function sameText(?string $a, ?string $b): bool
    {
        // Articles without text share the fingerprint of the empty string
        return $a !== null && $a === $b && $a !== ArticleFingerprint::fromContent('')->value;
    }
}
