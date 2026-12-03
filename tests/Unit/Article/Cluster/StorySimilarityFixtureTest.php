<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidate;
use App\Article\Cluster\StorySimilarity;
use App\Article\Cluster\StoryTokenizer;
use App\Article\Cluster\StoryTokens;
use App\Article\ValueObject\ArticleFingerprint;
use App\Shared\Text\StopWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Precision and recall of the rules on labelled headline pairs (tests/Fixtures/Cluster/story-pairs.php). Precision
 * comes first: a wrong merge is worse than a missed one, and embeddings (package 15 step 4) add recall. The rules
 * reach precision 1.0 and recall 0.525 there; the floors are those values rounded down to 0.05. The misses are
 * paraphrases, German compounds and German titles whose common nouns differ.
 */
#[CoversClass(StorySimilarity::class)]
#[CoversClass(StoryTokenizer::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryCandidate::class)]
#[UsesClass(StoryTokens::class)]
#[UsesClass(StopWords::class)]
#[UsesClass(ArticleFingerprint::class)]
final class StorySimilarityFixtureTest extends TestCase
{
    private const float MIN_PRECISION = 1.0;

    private const float MIN_RECALL = 0.5;

    public function testTheRulesKeepPrecisionAndRecallOnTheLabelledPairs(): void
    {
        /** @var list<array{string, list<string>, string, list<string>, bool}> $pairs */
        $pairs = require __DIR__ . '/../../../Fixtures/Cluster/story-pairs.php';
        $outcomes = [
            'true' => [
                'true' => 0,
                'false' => 0,
            ],
            'false' => [
                'true' => 0,
                'false' => 0,
            ],
        ];
        foreach ($pairs as [$titleA, $keywordsA, $titleB, $keywordsB, $sameStory]) {
            $outcomes[$sameStory ? 'true' : 'false'][$this->sameStory($titleA, $keywordsA, $titleB, $keywordsB) ? 'true' : 'false']++;
        }

        $truePositives = $outcomes['true']['true'];
        $message = json_encode($outcomes, \JSON_THROW_ON_ERROR);
        self::assertGreaterThanOrEqual(80, \count($pairs));
        self::assertGreaterThanOrEqual(self::MIN_PRECISION, $truePositives / ($truePositives + $outcomes['false']['true']), $message);
        self::assertGreaterThanOrEqual(self::MIN_RECALL, $truePositives / ($truePositives + $outcomes['true']['false']), $message);
    }

    /**
     * @param list<string> $keywordsA
     * @param list<string> $keywordsB
     */
    private function sameStory(string $titleA, array $keywordsA, string $titleB, array $keywordsB): bool
    {
        $tokenizer = new StoryTokenizer();
        $at = new \DateTimeImmutable('2026-12-03 09:00:00');
        $a = new StoryCandidate(new StoryArticle(1, 1, $titleA, $keywordsA, null, $at), $tokenizer->tokenize($titleA, $keywordsA));
        $b = new StoryCandidate(new StoryArticle(2, 2, $titleB, $keywordsB, null, $at), $tokenizer->tokenize($titleB, $keywordsB));

        return new StorySimilarity()->score($a, $b) !== null;
    }
}
