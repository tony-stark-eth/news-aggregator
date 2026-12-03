<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Text;

use App\Shared\Text\StopWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StopWords::class)]
final class StopWordsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function stopWords(): iterable
    {
        yield 'English' => ['the'];
        yield 'German' => ['und'];
        yield 'French' => ['avec'];
        yield 'upper case' => ['The'];
        yield 'multibyte upper case' => ['ÜBER'];
        yield 'headline verb' => ['says'];
    }

    #[DataProvider('stopWords')]
    public function testContainsFunctionWordsInAnyCase(string $word): void
    {
        self::assertTrue(StopWords::contains($word));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function contentWords(): iterable
    {
        yield 'start of New York' => ['New'];
        yield 'a name' => ['May'];
        yield 'a noun' => ['Bundestag'];
        yield 'empty' => [''];
    }

    #[DataProvider('contentWords')]
    public function testLeavesOtherWordsOut(string $word): void
    {
        self::assertFalse(StopWords::contains($word));
    }
}
