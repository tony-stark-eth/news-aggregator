<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryVector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryVector::class)]
final class StoryVectorTest extends TestCase
{
    /**
     * @return iterable<string, array{list<float>, list<float>, float}>
     */
    public static function pairs(): iterable
    {
        yield 'identical' => [[0.3, -0.4, 0.5], [0.3, -0.4, 0.5], 1.0];
        yield 'scaled' => [[1.0, 2.0], [2.0, 4.0], 1.0];
        yield 'orthogonal' => [[1.0, 0.0], [0.0, 1.0], 0.0];
        yield 'opposite' => [[1.0, 2.0], [-1.0, -2.0], -1.0];
        // 18 / 25, 9 / 20 and 2 / 5: whole numbers keep the result exact, as the threshold tests need
        yield 'exactly 0.72' => [[1.0, 0.0, 0.0, 0.0, 0.0], [18.0, 16.0, 6.0, 3.0, 0.0], 0.72];
        yield 'exactly 0.45' => [[1.0, 0.0, 0.0, 0.0, 0.0], [9.0, 17.0, 5.0, 2.0, 1.0], 0.45];
        yield 'exactly 0.4' => [[1.0, 0.0, 0.0, 0.0, 0.0], [2.0, 4.0, 2.0, 1.0, 0.0], 0.4];
        yield 'zero vector first' => [[0.0, 0.0], [1.0, 2.0], 0.0];
        yield 'zero vector second' => [[1.0, 2.0], [0.0, 0.0], 0.0];
        yield 'both empty' => [[], [], 0.0];
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     */
    #[DataProvider('pairs')]
    public function testCosine(array $a, array $b, float $expected): void
    {
        self::assertEqualsWithDelta($expected, StoryVector::of($a)->cosine(StoryVector::of($b)), 1e-12);
    }

    public function testTheThresholdPairsAreExact(): void
    {
        self::assertSame(0.72, StoryVector::of([1.0, 0.0, 0.0, 0.0, 0.0])->cosine(StoryVector::of([18.0, 16.0, 6.0, 3.0, 0.0])));
        self::assertSame(0.45, StoryVector::of([1.0, 0.0, 0.0, 0.0, 0.0])->cosine(StoryVector::of([9.0, 17.0, 5.0, 2.0, 1.0])));
        self::assertSame(0.4, StoryVector::of([1.0, 0.0, 0.0, 0.0, 0.0])->cosine(StoryVector::of([2.0, 4.0, 2.0, 1.0, 0.0])));
    }

    public function testVectorsOfDifferentLengthDoNotMatch(): void
    {
        self::assertNull(StoryVector::of([1.0, 0.0])->cosine(StoryVector::of([1.0, 0.0, 0.0])));
        self::assertNull(StoryVector::of([1.0, 0.0, 0.0])->cosine(StoryVector::of([1.0, 0.0])));
    }

    public function testReadsTheStoredText(): void
    {
        $stored = StoryVector::fromText('[0.6,-0.8,1.0E-5]');

        self::assertEqualsWithDelta(0.6, $stored->cosine(StoryVector::of([1.0, 0.0, 0.0])), 1e-9);
        self::assertEqualsWithDelta(-0.8, $stored->cosine(StoryVector::of([0.0, 1.0, 0.0])), 1e-9);
        self::assertNull($stored->cosine(StoryVector::of([1.0, 0.0])), 'three numbers');
    }

    public function testReadsTextWithSpacesAndLineBreaks(): void
    {
        self::assertSame(1.0, StoryVector::fromText(" [3, 4]\n")->cosine(StoryVector::of([3.0, 4.0])));
    }

    public function testAnEmptyTextIsAnEmptyVector(): void
    {
        self::assertSame(0.0, StoryVector::fromText('[]')->cosine(StoryVector::of([])));
        self::assertNull(StoryVector::fromText('[]')->cosine(StoryVector::of([1.0])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'not JSON' => ['[0.1,0.2'];
        yield 'a number' => ['5'];
        yield 'an object' => ['{"a":1}'];
        yield 'nested' => ['[[1]]'];
    }

    #[DataProvider('unreadable')]
    public function testUnreadableTextIsAnEmptyVector(string $text): void
    {
        self::assertSame(0.0, StoryVector::fromText($text)->cosine(StoryVector::of([])));
    }
}
