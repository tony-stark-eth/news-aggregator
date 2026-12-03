<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\Continuation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Continuation::class)]
final class ContinuationTest extends TestCase
{
    public function testItRoundTripsTheLastId(): void
    {
        self::assertSame('ff', Continuation::encode(255));
        self::assertSame(255, Continuation::decode('ff'));
        self::assertSame(1, Continuation::decode(Continuation::encode(1)));
        self::assertSame(0xFFFFFFFFFFFFFFF, Continuation::decode('fffffffffffffff'));
    }

    public function testAnythingElseMeansFromTheStart(): void
    {
        foreach ([null, '', '0', '000', 'FF', 'xyz', "ff\n", 'ffffffffffffffff', '-1'] as $continuation) {
            self::assertNull(Continuation::decode($continuation), var_export($continuation, true));
        }
    }
}
