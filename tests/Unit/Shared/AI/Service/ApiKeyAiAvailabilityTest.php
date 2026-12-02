<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Service;

use App\Shared\AI\Service\ApiKeyAiAvailability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiKeyAiAvailability::class)]
final class ApiKeyAiAvailabilityTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function keys(): iterable
    {
        yield 'key' => ['sk-or-v1-abc', true];
        yield 'empty' => ['', false];
        yield 'blank' => ["  \n", false];
    }

    #[DataProvider('keys')]
    public function testIsAvailableOnlyWithAKey(string $key, bool $available): void
    {
        self::assertSame($available, new ApiKeyAiAvailability($key)->isAvailable());
    }
}
