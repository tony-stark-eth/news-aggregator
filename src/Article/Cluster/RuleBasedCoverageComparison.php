<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Shared\Service\SettingsServiceInterface;

/**
 * The coverage comparison without a model (docs/todo/package-15-story-clusters.md, "Coverage without AI"): the
 * members in the order they were reported (`COALESCE(published_at, fetched_at)`, then id) with the time since the
 * first report, the tone spread, "same text as" for an equal fingerprint and, as "stresses", the keywords no other
 * member has. Keywords are compared in the first display language, the one the headlines are shown in.
 */
final readonly class RuleBasedCoverageComparison implements CoverageComparisonInterface
{
    public function __construct(
        private SettingsServiceInterface $settings,
    ) {
    }

    public function compare(StoryCluster $story, array $members): StoryCoverage
    {
        $ordered = self::inReportOrder($members);
        $last = $ordered === [] ? null : $ordered[\count($ordered) - 1];

        return new StoryCoverage(
            $this->timeline($ordered),
            self::sourceCount($ordered),
            $ordered === [] ? $story->getFirstSeenAt() : self::seenAt($ordered[0]),
            $last === null ? $story->getLastSeenAt() : self::seenAt($last),
            SentimentSpread::fromScores(self::sentimentScores($ordered)),
        );
    }

    /**
     * "first", then the time since the first report, rounded down: "+40 min", "+2 h", "+3 d".
     */
    public static function offset(int $index, int $seconds): string
    {
        if ($index === 0) {
            return 'first';
        }

        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return \sprintf('+%d min', $minutes);
        }

        $hours = intdiv($minutes, 60);

        return $hours < 48 ? \sprintf('+%d h', $hours) : \sprintf('+%d d', intdiv($hours, 24));
    }

    /**
     * @param list<Article> $ordered
     *
     * @return list<CoverageMember>
     */
    private function timeline(array $ordered): array
    {
        $language = trim(explode(',', $this->settings->getDisplayLanguages())[0]);
        $keywords = array_map(static fn (Article $article): array => self::keywordSet($article, $language), $ordered);
        $sameText = self::sameTextAs($ordered);

        $timeline = [];
        foreach ($ordered as $index => $article) {
            $timeline[] = new CoverageMember(
                $article,
                self::seenAt($article),
                self::offset($index, self::seenAt($article)->getTimestamp() - self::seenAt($ordered[0])->getTimestamp()),
                $article->getTitle(),
                self::originalHeadline($article),
                $sameText[$index],
                self::stresses($keywords, $index),
            );
        }

        return $timeline;
    }

    /**
     * @param list<Article> $members
     *
     * @return list<Article>
     */
    private static function inReportOrder(array $members): array
    {
        usort($members, static fn (Article $a, Article $b): int => [self::seenAt($a), (int) $a->getId()] <=> [self::seenAt($b), (int) $b->getId()]);

        return $members;
    }

    private static function seenAt(Article $article): \DateTimeImmutable
    {
        return $article->getPublishedAt() ?? $article->getFetchedAt();
    }

    private static function originalHeadline(Article $article): ?string
    {
        $original = $article->getTitleOriginal();

        return $original === null || $original === $article->getTitle() ? null : $original;
    }

    /**
     * Per member, the source of the first earlier member with the same fingerprint (wire copy), else null.
     *
     * @param list<Article> $ordered
     *
     * @return list<?string>
     */
    private static function sameTextAs(array $ordered): array
    {
        $firstSource = [];
        $result = [];
        foreach ($ordered as $article) {
            $fingerprint = (string) $article->getFingerprint();
            $result[] = $fingerprint === '' ? null : ($firstSource[$fingerprint] ?? null);
            $firstSource[$fingerprint] ??= $article->getSource()->getName();
        }

        return $result;
    }

    /**
     * Lower-cased keyword => keyword as written, in the first display language when the article was translated.
     *
     * @return array<string, string>
     */
    private static function keywordSet(Article $article, string $language): array
    {
        $keywords = $article->getTranslation($language)['keywords'] ?? $article->getKeywords() ?? [];

        $set = [];
        foreach ($keywords as $keyword) {
            $set[mb_strtolower(trim($keyword))] ??= trim($keyword);
        }
        unset($set['']);

        return $set;
    }

    /**
     * The member's keywords that no other member has; none when no other member has keywords to compare with.
     *
     * @param list<array<string, string>> $keywords
     *
     * @return list<string>
     */
    private static function stresses(array $keywords, int $index): array
    {
        $rest = $keywords;
        unset($rest[$index]);
        // array_replace keeps numeric keys ("2026") as they are; array_merge would renumber them
        $others = array_replace([], ...$rest);

        return $others === [] ? [] : array_values(array_diff_key($keywords[$index], $others));
    }

    /**
     * @param list<Article> $ordered
     */
    private static function sourceCount(array $ordered): int
    {
        return \count(array_unique(array_map(static fn (Article $article): int => spl_object_id($article->getSource()), $ordered)));
    }

    /**
     * @param list<Article> $ordered
     *
     * @return array<int, float>
     */
    private static function sentimentScores(array $ordered): array
    {
        return array_filter(
            array_map(static fn (Article $article): ?float => $article->getSentimentScore(), $ordered),
            static fn (?float $score): bool => $score !== null,
        );
    }
}
