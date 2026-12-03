<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Util;

use App\Shared\Util\Percentile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Percentile::class)]
final class PercentileTest extends TestCase
{
    /**
     * @return iterable<string, array{list<int>, int, ?int}>
     */
    public static function cases(): iterable
    {
        yield 'empty' => [[], 50, null];
        yield 'one value' => [[7], 90, 7];
        yield 'median of four' => [[1, 2, 3, 4], 50, 2];
        yield 'p90 of ten' => [[1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 90, 9];
        yield 'p90 of eleven' => [[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], 90, 10];
        yield 'p10 of eleven rounds up' => [[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], 10, 2];
        yield 'zero percent' => [[3, 4], 0, 3];
    }

    /**
     * @param list<int> $sorted
     */
    #[DataProvider('cases')]
    public function testNearestRank(array $sorted, int $percent, ?int $expected): void
    {
        self::assertSame($expected, Percentile::nearestRank($sorted, $percent));
    }
}
