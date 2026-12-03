<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Twig;

use App\Shared\Twig\DurationExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DurationExtension::class)]
final class DurationExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{?int, string}>
     */
    public static function durations(): iterable
    {
        yield 'none' => [null, '–'];
        yield 'zero' => [0, '0 s'];
        yield 'below a minute' => [59, '59 s'];
        yield 'one minute' => [60, '1 min'];
        yield 'minutes rounded' => [89, '1 min'];
        yield 'minutes rounded up' => [90, '2 min'];
        yield 'below an hour' => [3599, '60 min'];
        yield 'one hour' => [3600, '1 h'];
        yield 'hours with a decimal' => [5400, '1.5 h'];
    }

    #[DataProvider('durations')]
    public function testDurationShort(?int $seconds, string $expected): void
    {
        self::assertSame($expected, new DurationExtension()->durationShort($seconds));
    }
}
