<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * One line of the status overview on the pipeline page: a traffic light and a sentence that says why.
 * The key is the id of the section with the details (`pipeline-<key>`).
 */
final readonly class PipelineState
{
    public const string FEEDS = 'feeds';

    public const string FULL_TEXT = 'fulltext';

    public const string ENRICHMENT = 'enrichment';

    public const string EMBEDDINGS = 'embeddings';

    public const string SENTIMENT = 'sentiment';

    public function __construct(
        public string $key,
        public string $title,
        public StatusLevel $level,
        public string $sentence,
    ) {
    }

    /**
     * @param array{enabled: int, healthy: int, degraded: int, failing: int, ...} $feedStats
     */
    public static function feeds(array $feedStats): self
    {
        [$level, $sentence] = match (true) {
            $feedStats['failing'] > 0 => [StatusLevel::Fail, self::count($feedStats['failing'], 'source is', 'sources are') . ' failing.'],
            $feedStats['degraded'] > 0 => [StatusLevel::Warn, self::count($feedStats['degraded'], 'source is', 'sources are') . ' degraded.'],
            $feedStats['enabled'] === 0 => [StatusLevel::Ok, 'No enabled sources.'],
            default => [StatusLevel::Ok, $feedStats['healthy'] . ' healthy, none failing or degraded.'],
        };

        return new self(self::FEEDS, 'Feed fetch', $level, $sentence);
    }

    public static function fullText(int $failedLastDay, int $pending): self
    {
        [$level, $sentence] = match (true) {
            $failedLastDay > 0 => [StatusLevel::Warn, self::count($failedLastDay, 'page', 'pages') . ' could not be fetched in the last 24 hours.'],
            $pending > 0 => [StatusLevel::Busy, self::count($pending, 'article waits', 'articles wait') . ' for the full text.'],
            default => [StatusLevel::Ok, 'No failures in the last 24 hours.'],
        };

        return new self(self::FULL_TEXT, 'Full-text fetch', $level, $sentence);
    }

    public static function enrichment(int $queueDepth, int $enrichedLastDay): self
    {
        return new self(
            self::ENRICHMENT,
            'AI enrichment',
            $queueDepth > 0 ? StatusLevel::Busy : StatusLevel::Ok,
            $queueDepth > 0
                ? self::count($queueDepth, 'article is', 'articles are') . ' queued.'
                : 'Queue empty, ' . self::count($enrichedLastDay, 'article', 'articles') . ' enriched in the last 24 hours.',
        );
    }

    /**
     * @param array{without_embedding: int, ...} $embeddingStats
     */
    public static function embeddings(array $embeddingStats, ?int $returnedDimensions, int $columnDimensions, bool $paused): self
    {
        [$level, $sentence] = match (true) {
            $returnedDimensions !== null => [
                StatusLevel::Fail,
                \sprintf('The model returns %d dimensions, the column holds %d.', $returnedDimensions, $columnDimensions),
            ],
            $paused => [StatusLevel::Warn, 'The model is paused after repeated failures.'],
            $embeddingStats['without_embedding'] > 0 => [
                StatusLevel::Busy,
                self::count($embeddingStats['without_embedding'], 'article has', 'articles have') . ' no embedding yet.',
            ],
            default => [StatusLevel::Ok, 'Every article has an embedding.'],
        };

        return new self(self::EMBEDDINGS, 'Embeddings', $level, $sentence);
    }

    /**
     * @param array{unscored: int, ...} $sentimentStats
     */
    public static function sentiment(array $sentimentStats): self
    {
        $unscored = $sentimentStats['unscored'];

        return new self(
            self::SENTIMENT,
            'Sentiment',
            $unscored > 0 ? StatusLevel::Busy : StatusLevel::Ok,
            $unscored > 0 ? self::count($unscored, 'article is', 'articles are') . ' not scored yet.' : 'Every article is scored.',
        );
    }

    private static function count(int $count, string $singular, string $plural): string
    {
        return $count . ' ' . ($count === 1 ? $singular : $plural);
    }
}
