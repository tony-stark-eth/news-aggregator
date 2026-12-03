<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidate;
use App\Article\Cluster\StorySimilarity;
use App\Article\Cluster\StoryTokens;
use App\Article\ValueObject\ArticleFingerprint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StorySimilarity::class)]
#[CoversClass(StoryTokens::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryCandidate::class)]
#[UsesClass(ArticleFingerprint::class)]
final class StorySimilarityTest extends TestCase
{
    private StorySimilarity $similarity;

    protected function setUp(): void
    {
        $this->similarity = new StorySimilarity();
    }

    public function testTheSameSourceNeverMatches(): void
    {
        $tokens = $this->tokens(['a', 'b', 'c']);

        self::assertNull($this->similarity->score($this->candidate(1, $tokens, 'same'), $this->candidate(1, $tokens, 'same')));
    }

    public function testTheSameTextFromAnotherSourceMatchesWithoutSharedWords(): void
    {
        self::assertSame(1.0, $this->similarity->score(
            $this->candidate(1, $this->tokens(['a', 'b']), 'wire'),
            $this->candidate(2, $this->tokens(['x', 'y']), 'wire'),
        ));
    }

    public function testDifferentTextFallsBackToTheWords(): void
    {
        self::assertNull($this->similarity->score(
            $this->candidate(1, $this->tokens(['a', 'b']), 'one'),
            $this->candidate(2, $this->tokens(['x', 'y']), 'two'),
        ));
        self::assertSame(1.0, $this->similarity->score(
            $this->candidate(1, $this->tokens(['a', 'b', 'c']), 'one'),
            $this->candidate(2, $this->tokens(['a', 'b', 'c']), null),
        ));
    }

    public function testArticlesWithoutTextDoNotMatchByTheirFingerprint(): void
    {
        $empty = ArticleFingerprint::fromContent('')->value;

        self::assertNull($this->similarity->score(
            $this->candidate(1, $this->tokens(['a', 'b']), $empty),
            $this->candidate(2, $this->tokens(['x', 'y']), $empty),
        ));
    }

    public function testArticlesWithoutFingerprintDoNotMatchEachOther(): void
    {
        self::assertNull($this->similarity->score(
            $this->candidate(1, $this->tokens(['a', 'b']), null),
            $this->candidate(2, $this->tokens(['x', 'y']), null),
        ));
    }

    public function testDiceAtTheThresholdMatches(): void
    {
        // 8 of 20 tokens shared on each side: 2 * 8 / 40 = 0.4
        $a = $this->tokens(['s1', 's2', 's3'], [...$this->range('s', 4, 8), ...$this->range('a', 1, 12)]);
        $b = $this->tokens(['s1', 's2', 's3'], [...$this->range('s', 4, 8), ...$this->range('b', 1, 12)]);

        self::assertSame(0.4, $this->similarity->dice($a, $b));
    }

    public function testDiceBelowTheThresholdDoesNotMatch(): void
    {
        // 2 * 7 / 40 = 0.35
        $a = $this->tokens(['s1', 's2', 's3'], [...$this->range('s', 4, 7), ...$this->range('a', 1, 13)]);
        $b = $this->tokens(['s1', 's2', 's3'], [...$this->range('s', 4, 7), ...$this->range('b', 1, 13)]);

        self::assertNull($this->similarity->dice($a, $b));
    }

    public function testThreeSharedTokensAreEnough(): void
    {
        self::assertSame(1.0, $this->similarity->dice($this->tokens(['a', 'b'], ['k']), $this->tokens(['a', 'b'], ['k'])));
    }

    public function testTwoSharedTokensAreNotEnough(): void
    {
        self::assertNull($this->similarity->dice($this->tokens(['a', 'b']), $this->tokens(['a', 'b'])));
    }

    public function testKeywordsAloneNeverDecide(): void
    {
        self::assertNull($this->similarity->dice($this->tokens(['a', 'x'], ['k', 'l']), $this->tokens(['a', 'y'], ['k', 'l'])));
    }

    public function testASharedRubricDoesNotCountAsSharedTitle(): void
    {
        $a = $this->tokens(['ukrain', 'krieg', 'x1'], ['k1'], ['x1']);
        $b = $this->tokens(['ukrain', 'krieg', 'y1'], ['k1'], ['y1']);

        self::assertNull($this->similarity->dice($a, $b));
    }

    public function testOneSharedWordOutsideTheRubricIsEnough(): void
    {
        $a = $this->tokens(['hambur', 'linien'], ['k1'], ['linien']);
        $b = $this->tokens(['hambur', 'linien'], ['k1'], ['linien']);

        self::assertSame(1.0, $this->similarity->dice($a, $b));
    }

    public function testARubricWordInTheOtherHeadlineCounts(): void
    {
        $a = $this->tokens(['ukrain', 'krieg', 'x1'], ['k1'], ['x1']);
        $b = $this->tokens(['ukrain', 'krieg', 'y1'], ['k1']);

        self::assertNotNull($this->similarity->dice($a, $b));
    }

    public function testTitlesThatNameDifferentThingsDoNotMatch(): void
    {
        $a = $this->tokens(['merz', 'trifft', 'macron', 'paris'], entities: ['merz', 'macron', 'paris']);
        $b = $this->tokens(['merz', 'trifft', 'meloni', 'rom'], ['merz'], entities: ['merz', 'meloni', 'rom']);

        self::assertTrue($this->similarity->entitiesConflict($a, $b));
        self::assertNull($this->similarity->dice($a, $b));
    }

    public function testAnEntityOnOneSideOnlyIsNoConflict(): void
    {
        $a = $this->tokens(['buffet', 'dies', 'omaha'], entities: ['buffet', 'omaha']);
        $b = $this->tokens(['buffet', 'dies', 'omaha', 'tribut'], entities: ['buffet', 'tribut']);

        self::assertFalse($this->similarity->entitiesConflict($a, $b));
        self::assertFalse($this->similarity->entitiesConflict($b, $a));
    }

    public function testAnEntityFoundInTheOtherKeywordsIsShared(): void
    {
        $a = $this->tokens(['strike', 'kyiv'], entities: ['kyiv']);
        $b = $this->tokens(['strike', 'ukrain'], ['kyiv'], entities: ['ukrain']);

        self::assertFalse($this->similarity->entitiesConflict($a, $b));
    }

    public function testInGermanTitlesThreeSharedEntitiesOutweighAConflict(): void
    {
        $a = $this->tokens(['bahn', 'sicher', 'millio', 'euro'], entities: ['bahn', 'sicher', 'millio', 'euro'], german: true);
        $b = $this->tokens(['bahn', 'sicher', 'geld'], entities: ['bahn', 'sicher', 'geld']);
        $c = $this->tokens(['bahn', 'sicher', 'millio', 'geld'], entities: ['bahn', 'sicher', 'millio', 'geld']);

        self::assertTrue($this->similarity->entitiesConflict($a, $b), 'two shared');
        self::assertTrue($this->similarity->entitiesConflict($b, $a), 'either side may be German');
        self::assertFalse($this->similarity->entitiesConflict($a, $c), 'three shared');
        self::assertFalse($this->similarity->entitiesConflict($c, $a));
    }

    public function testInOtherTitlesSharedEntitiesDoNotHelp(): void
    {
        $a = $this->tokens(['bahn', 'sicher', 'millio', 'euro'], entities: ['bahn', 'sicher', 'millio', 'euro']);
        $c = $this->tokens(['bahn', 'sicher', 'millio', 'geld'], entities: ['bahn', 'sicher', 'millio', 'geld']);

        self::assertTrue($this->similarity->entitiesConflict($a, $c));
    }

    public function testRelatedIgnoresTheSource(): void
    {
        $tokens = $this->tokens(['a', 'b', 'c']);

        self::assertNull($this->similarity->score($this->candidate(1, $tokens, null), $this->candidate(1, $tokens, null)));
        self::assertTrue($this->similarity->related($this->candidate(1, $tokens, null), $this->candidate(1, $tokens, null)));
        self::assertTrue($this->similarity->related($this->candidate(1, $this->tokens(['x', 'y']), 'wire'), $this->candidate(1, $this->tokens(['z']), 'wire')));
        self::assertFalse($this->similarity->related($this->candidate(1, $this->tokens(['a', 'x']), null), $this->candidate(2, $this->tokens(['a', 'y']), null)));
    }

    /**
     * @param list<string> $title
     * @param list<string> $keywords
     * @param list<string>|null $headline
     * @param list<string> $entities
     */
    private function tokens(array $title, array $keywords = [], ?array $headline = null, array $entities = [], bool $german = false): StoryTokens
    {
        return new StoryTokens(
            array_fill_keys($title, true),
            array_fill_keys($keywords, true),
            $headline === null ? null : array_fill_keys($headline, true),
            array_fill_keys($entities, true),
            $german,
        );
    }

    private function candidate(int $sourceId, StoryTokens $tokens, ?string $fingerprint): StoryCandidate
    {
        $article = new StoryArticle($sourceId * 10, $sourceId, 'title', [], $fingerprint, new \DateTimeImmutable('2026-12-03 09:00:00'));

        return new StoryCandidate($article, $tokens);
    }

    /**
     * @return list<string>
     */
    private function range(string $prefix, int $from, int $to): array
    {
        return array_map(static fn (int $i): string => $prefix . $i, range($from, $to));
    }
}
