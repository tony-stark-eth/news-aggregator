<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\ReaderApi\Fever\FeverKeyExtractor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(FeverKeyExtractor::class)]
final class FeverKeyExtractorTest extends TestCase
{
    public function testTheKeyComesFromThePostBodyInLowerCase(): void
    {
        $request = new Request(request: [
            'api_key' => 'ABCDEF0123456789abcdef0123456789',
        ]);

        self::assertSame('abcdef0123456789abcdef0123456789', new FeverKeyExtractor()->extractAccessToken($request));
    }

    /**
     * @return iterable<string, array{Request}>
     */
    public static function requestsWithoutAKey(): iterable
    {
        yield 'no key' => [new Request()];
        yield 'in the query string' => [new Request(query: [
            'api_key' => str_repeat('a', 32),
        ])];
        yield 'too short' => [new Request(request: [
            'api_key' => str_repeat('a', 31),
        ])];
        yield 'too long' => [new Request(request: [
            'api_key' => str_repeat('a', 33),
        ])];
        yield 'not hex' => [new Request(request: [
            'api_key' => str_repeat('g', 32),
        ])];
        yield 'with a line break' => [new Request(request: [
            'api_key' => str_repeat('a', 32) . "\n",
        ])];
        yield 'with a prefix' => [new Request(request: [
            'api_key' => 'x' . str_repeat('a', 32),
        ])];
        yield 'an array' => [new Request(request: [
            'api_key' => [str_repeat('a', 32)],
        ])];
    }

    #[DataProvider('requestsWithoutAKey')]
    public function testAnythingButThirtyTwoHexCharactersIsNoKey(Request $request): void
    {
        self::assertNull(new FeverKeyExtractor()->extractAccessToken($request));
    }
}
