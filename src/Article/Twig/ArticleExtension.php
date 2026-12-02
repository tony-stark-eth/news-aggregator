<?php

declare(strict_types=1);

namespace App\Article\Twig;

use App\Article\Entity\Article;
use App\Article\Service\ScoringServiceInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final readonly class ArticleExtension
{
    private const int WORDS_PER_MINUTE = 200;

    /**
     * Sentiment below this magnitude reads as neutral: no tone chip.
     */
    private const float TONE_THRESHOLD = 0.3;

    public function __construct(
        private ScoringServiceInterface $scoringService,
    ) {
    }

    /**
     * Returns estimated reading time in minutes, or null when no text is available.
     */
    /**
     * Returns estimated reading time in minutes, or null when content is too short
     * for a meaningful estimate (RSS feeds often provide only a brief excerpt).
     */
    #[AsTwigFilter(name: 'reading_time')]
    public function readingTime(?string $text): ?int
    {
        if ($text === null || $text === '') {
            return null;
        }

        $wordCount = str_word_count($text);

        // Don't show reading time for short excerpts (< 100 words) — the estimate
        // would always be "1 min" which adds no value. Full-text fetch (#71 T2-A)
        // would provide meaningful content for this calculation.
        if ($wordCount < 100) {
            return null;
        }

        return (int) ceil($wordCount / self::WORDS_PER_MINUTE);
    }

    /**
     * Returns score breakdown percentages for tooltip display.
     *
     * @return array{recency: int, category: int, source: int, enrichment: int}|null
     */
    /**
     * The tone chip of an article card ("Upbeat +0.6"), or null while the sentiment is unknown or too weak to
     * matter (docs/ux/audit-2026-12.md, UX-09).
     *
     * @return array{label: 'Upbeat'|'Tense', value: string, positive: bool}|null
     */
    #[AsTwigFunction(name: 'article_tone')]
    public function tone(?float $sentiment): ?array
    {
        if ($sentiment === null || abs($sentiment) < self::TONE_THRESHOLD) {
            return null;
        }

        $positive = $sentiment > 0;

        return [
            'label' => $positive ? 'Upbeat' : 'Tense',
            // A real minus sign, so "+0.6" and "−0.6" line up
            'value' => str_replace('-', "\u{2212}", sprintf('%+.1f', $sentiment)),
            'positive' => $positive,
        ];
    }

    /**
     * @return array{recency: int, category: int, source: int, enrichment: int}|null
     */
    #[AsTwigFunction(name: 'score_breakdown')]
    public function scoreBreakdown(Article $article): ?array
    {
        if ($article->getScore() === null) {
            return null;
        }

        $breakdown = $this->scoringService->breakdown($article);

        return [
            'recency' => (int) round($breakdown['recency'] * 100),
            'category' => (int) round($breakdown['category'] * 100),
            'source' => (int) round($breakdown['source'] * 100),
            'enrichment' => (int) round($breakdown['enrichment'] * 100),
        ];
    }
}
