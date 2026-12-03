<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Service;

use App\Article\Service\SourceDuplicates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceDuplicates::class)]
final class SourceDuplicatesTest extends TestCase
{
    public function testAStoredUrlIsADuplicate(): void
    {
        $duplicates = new SourceDuplicates(['https://example.com/existing']);

        self::assertTrue($duplicates->isDuplicate('https://example.com/existing', 'Any Title', null));
        self::assertFalse($duplicates->isDuplicate('https://example.com/new', 'Any Title', null));
    }

    public function testTheSameFingerprintOfTheSourceIsADuplicate(): void
    {
        $duplicates = $this->withStored('Original headline', 'abc123');

        self::assertTrue($duplicates->isDuplicate('https://example.com/new', 'Reworded headline entirely', 'abc123'));
        self::assertFalse($duplicates->isDuplicate('https://example.com/new', 'Reworded headline entirely', 'def456'));
        self::assertFalse($duplicates->isDuplicate('https://example.com/new', 'Reworded headline entirely', null));
    }

    public function testAStoredArticleWithoutFingerprintMatchesNoFingerprint(): void
    {
        $duplicates = $this->withStored('Original headline', null);

        self::assertFalse($duplicates->isDuplicate('https://example.com/new', 'Something else', ''));
    }

    #[DataProvider('provideTitles')]
    public function testTitleSimilarity(string $stored, string $title, bool $duplicate): void
    {
        self::assertSame($duplicate, $this->withStored($stored, null)->isDuplicate('https://example.com/new', $title, null));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideTitles(): iterable
    {
        yield 'almost the same' => ['Breaking: Major Event Happens Today', 'Breaking: Major Event Happens Today!', true];
        yield 'different' => ['Completely different article about sports', 'Technology news about quantum computing', false];
        // 17 of 20 characters: exactly 85 %
        yield 'at the threshold' => ['abcdefghijklmnopqrst', 'abcdefghijklmnopqXXX', true];
        // 16 of 20 characters: 80 %
        yield 'below the threshold' => ['abcdefghijklmnopqrst', 'abcdefghijklmnopXXXX', false];
        yield 'case does not count' => ['Exact Match Title Here', 'exact match title here', true];
        // strtolower would leave the capitals and compare at about 50 %
        yield 'upper case umlauts in the new title' => ['üöäüöäüöäüöäüöäüöäüöä', 'ÜÖÄÜÖÄÜÖÄÜÖÄÜÖÄÜÖÄÜÖÄ', true];
        yield 'upper case umlauts in the stored title' => ['ÖÄÜÖÄÜÖÄÜÖÄÜÖÄÜÖÄÜÖÄÜ', 'öäüöäüöäüöäüöäüöäüöäü', true];
        yield 'padding of the stored title' => ['  hi  ', 'hi', true];
        yield 'padding of the new title' => ['x', '  x  ', true];
        yield 'empty title' => ['Some existing article', '', false];
        yield 'blank title' => ['   ', '   ', false];
    }

    public function testAnyOfTheStoredTitlesCounts(): void
    {
        $duplicates = new SourceDuplicates([], static fn (): array => [
            [
                'title' => 'Unrelated first headline',
                'fingerprint' => null,
            ],
            [
                'title' => 'Budget passes parliament',
                'fingerprint' => null,
            ],
        ]);

        self::assertTrue($duplicates->isDuplicate('https://example.com/new', 'Budget passes parliament', null));
    }

    public function testRememberedItemsAreDuplicates(): void
    {
        $duplicates = new SourceDuplicates([]);
        $duplicates->remember('https://example.com/a', 'Budget passes parliament', 'fp-a');

        self::assertTrue($duplicates->isDuplicate('https://example.com/a', 'Other', null));
        self::assertTrue($duplicates->isDuplicate('https://example.com/b', 'Budget passes parliament', null));
        self::assertTrue($duplicates->isDuplicate('https://example.com/c', 'Unrelated', 'fp-a'));
        self::assertFalse($duplicates->isDuplicate('https://example.com/d', 'Unrelated', 'fp-d'));
    }

    public function testRememberingABlankTitleDoesNotMakeEveryBlankTitleADuplicate(): void
    {
        $duplicates = new SourceDuplicates([]);
        $duplicates->remember('https://example.com/a', '  ', null);

        self::assertFalse($duplicates->isDuplicate('https://example.com/b', '', null));
    }

    public function testTheLoaderRunsOnceAndOnlyWhenAnUnknownUrlIsChecked(): void
    {
        $loads = new \ArrayObject();
        $duplicates = new SourceDuplicates(['https://example.com/known'], static function () use ($loads): array {
            $loads->append(true);

            return [[
                'title' => 'Stored headline',
                'fingerprint' => null,
            ]];
        });

        $duplicates->isDuplicate('https://example.com/known', 'Stored headline', null);
        self::assertCount(0, $loads);

        self::assertTrue($duplicates->isDuplicate('https://example.com/new', 'Stored headline', null));
        self::assertTrue($duplicates->isDuplicate('https://example.com/new2', 'Stored headline', null));
        self::assertCount(1, $loads);
    }

    public function testStoredTitlesStayAfterRemember(): void
    {
        $duplicates = new SourceDuplicates([], static fn (): array => [[
            'title' => 'Stored headline',
            'fingerprint' => 'fp-s',
        ]]);
        $duplicates->remember('https://example.com/a', 'New headline', null);

        self::assertTrue($duplicates->isDuplicate('https://example.com/b', 'Stored headline', null));
        self::assertTrue($duplicates->isDuplicate('https://example.com/c', 'Unrelated', 'fp-s'));
    }

    private function withStored(string $title, ?string $fingerprint): SourceDuplicates
    {
        return new SourceDuplicates([], static fn (): array => [[
            'title' => $title,
            'fingerprint' => $fingerprint,
        ]]);
    }
}
