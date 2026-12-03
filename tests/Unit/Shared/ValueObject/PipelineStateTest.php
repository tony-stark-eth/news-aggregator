<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\ValueObject;

use App\Shared\ValueObject\PipelineState;
use App\Shared\ValueObject\StatusLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PipelineState::class)]
final class PipelineStateTest extends TestCase
{
    /**
     * @return iterable<string, array{array{enabled: int, healthy: int, degraded: int, failing: int}, StatusLevel, string}>
     */
    public static function feeds(): iterable
    {
        yield 'one failing beats degraded' => [[
            'enabled' => 5,
            'healthy' => 2,
            'degraded' => 2,
            'failing' => 1,
        ], StatusLevel::Fail, '1 source is failing.'];
        yield 'several failing' => [[
            'enabled' => 5,
            'healthy' => 3,
            'degraded' => 0,
            'failing' => 2,
        ], StatusLevel::Fail, '2 sources are failing.'];
        yield 'one degraded' => [[
            'enabled' => 5,
            'healthy' => 4,
            'degraded' => 1,
            'failing' => 0,
        ], StatusLevel::Warn, '1 source is degraded.'];
        yield 'several degraded' => [[
            'enabled' => 5,
            'healthy' => 2,
            'degraded' => 3,
            'failing' => 0,
        ], StatusLevel::Warn, '3 sources are degraded.'];
        yield 'none enabled' => [[
            'enabled' => 0,
            'healthy' => 0,
            'degraded' => 0,
            'failing' => 0,
        ], StatusLevel::Ok, 'No enabled sources.'];
        yield 'all healthy' => [[
            'enabled' => 4,
            'healthy' => 4,
            'degraded' => 0,
            'failing' => 0,
        ], StatusLevel::Ok, '4 healthy, none failing or degraded.'];
    }

    /**
     * @param array{enabled: int, healthy: int, degraded: int, failing: int} $stats
     */
    #[DataProvider('feeds')]
    public function testFeeds(array $stats, StatusLevel $level, string $sentence): void
    {
        $state = PipelineState::feeds($stats);

        self::assertSame(PipelineState::FEEDS, $state->key);
        self::assertSame('Feed fetch', $state->title);
        self::assertSame($level, $state->level);
        self::assertSame($sentence, $state->sentence);
    }

    /**
     * @return iterable<string, array{int, int, StatusLevel, string}>
     */
    public static function fullText(): iterable
    {
        yield 'one failure beats pending' => [1, 9, StatusLevel::Warn, '1 page could not be fetched in the last 24 hours.'];
        yield 'failures' => [7, 0, StatusLevel::Warn, '7 pages could not be fetched in the last 24 hours.'];
        yield 'one pending' => [0, 1, StatusLevel::Busy, '1 article waits for the full text.'];
        yield 'pending' => [0, 4, StatusLevel::Busy, '4 articles wait for the full text.'];
        yield 'quiet' => [0, 0, StatusLevel::Ok, 'No failures in the last 24 hours.'];
    }

    #[DataProvider('fullText')]
    public function testFullText(int $failed, int $pending, StatusLevel $level, string $sentence): void
    {
        $state = PipelineState::fullText($failed, $pending);

        self::assertSame(PipelineState::FULL_TEXT, $state->key);
        self::assertSame('Full-text fetch', $state->title);
        self::assertSame($level, $state->level);
        self::assertSame($sentence, $state->sentence);
    }

    /**
     * @return iterable<string, array{int, int, StatusLevel, string}>
     */
    public static function enrichment(): iterable
    {
        yield 'one queued' => [1, 30, StatusLevel::Busy, '1 article is queued.'];
        yield 'queued' => [12, 30, StatusLevel::Busy, '12 articles are queued.'];
        yield 'empty, one enriched' => [0, 1, StatusLevel::Ok, 'Queue empty, 1 article enriched in the last 24 hours.'];
        yield 'empty' => [0, 30, StatusLevel::Ok, 'Queue empty, 30 articles enriched in the last 24 hours.'];
    }

    #[DataProvider('enrichment')]
    public function testEnrichment(int $queueDepth, int $enriched, StatusLevel $level, string $sentence): void
    {
        $state = PipelineState::enrichment($queueDepth, $enriched);

        self::assertSame(PipelineState::ENRICHMENT, $state->key);
        self::assertSame('AI enrichment', $state->title);
        self::assertSame($level, $state->level);
        self::assertSame($sentence, $state->sentence);
    }

    /**
     * @return iterable<string, array{int, ?int, bool, StatusLevel, string}>
     */
    public static function embeddings(): iterable
    {
        yield 'mismatch beats everything' => [5, 768, true, StatusLevel::Fail, 'The model returns 768 dimensions, the column holds 2048.'];
        yield 'paused beats missing' => [5, null, true, StatusLevel::Warn, 'The model is paused after repeated failures.'];
        yield 'one missing' => [1, null, false, StatusLevel::Busy, '1 article has no embedding yet.'];
        yield 'missing' => [5, null, false, StatusLevel::Busy, '5 articles have no embedding yet.'];
        yield 'complete' => [0, null, false, StatusLevel::Ok, 'Every article has an embedding.'];
    }

    #[DataProvider('embeddings')]
    public function testEmbeddings(int $without, ?int $returned, bool $paused, StatusLevel $level, string $sentence): void
    {
        $state = PipelineState::embeddings([
            'without_embedding' => $without,
        ], $returned, 2048, $paused);

        self::assertSame(PipelineState::EMBEDDINGS, $state->key);
        self::assertSame('Embeddings', $state->title);
        self::assertSame($level, $state->level);
        self::assertSame($sentence, $state->sentence);
    }

    /**
     * @return iterable<string, array{int, StatusLevel, string}>
     */
    public static function sentiment(): iterable
    {
        yield 'one unscored' => [1, StatusLevel::Busy, '1 article is not scored yet.'];
        yield 'unscored' => [8, StatusLevel::Busy, '8 articles are not scored yet.'];
        yield 'complete' => [0, StatusLevel::Ok, 'Every article is scored.'];
    }

    #[DataProvider('sentiment')]
    public function testSentiment(int $unscored, StatusLevel $level, string $sentence): void
    {
        $state = PipelineState::sentiment([
            'unscored' => $unscored,
        ]);

        self::assertSame(PipelineState::SENTIMENT, $state->key);
        self::assertSame('Sentiment', $state->title);
        self::assertSame($level, $state->level);
        self::assertSame($sentence, $state->sentence);
    }
}
