<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\SentimentSpread;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SentimentSpread::class)]
final class SentimentSpreadTest extends TestCase
{
    public function testNoScoresHaveNoSpread(): void
    {
        self::assertNull(SentimentSpread::fromScores([]));
    }

    public function testLowestMeanAndHighest(): void
    {
        $spread = SentimentSpread::fromScores([0.4, -0.8, 0.1]);

        self::assertInstanceOf(SentimentSpread::class, $spread);
        self::assertSame(-0.8, $spread->min);
        self::assertEqualsWithDelta(-0.1, $spread->mean, 0.0001);
        self::assertSame(0.4, $spread->max);
    }

    public function testOneScoreIsAllThree(): void
    {
        $spread = SentimentSpread::fromScores([-0.5]);

        self::assertInstanceOf(SentimentSpread::class, $spread);
        self::assertSame([-0.5, -0.5, -0.5], [$spread->min, $spread->mean, $spread->max]);
    }
}
