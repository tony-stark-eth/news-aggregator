<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\ItemId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ItemId::class)]
final class ItemIdTest extends TestCase
{
    public function testItIsWrittenInTheLongFormAndAsDecimal(): void
    {
        $id = ItemId::of(255);

        self::assertSame('tag:google.com,2005:reader/item/00000000000000ff', $id->longForm());
        self::assertSame('255', $id->decimal());
        self::assertSame(255, $id->id);
        self::assertSame('tag:google.com,2005:reader/item/7fffffffffffffff', ItemId::of(\PHP_INT_MAX)->longForm());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function validIds(): iterable
    {
        yield 'long form' => ['tag:google.com,2005:reader/item/00000000000000ff', 255];
        yield 'long form, upper case' => ['TAG:google.com,2005:reader/item/00000000000000FF', 255];
        yield 'long form, padded with spaces' => ['  tag:google.com,2005:reader/item/0000000000000010 ', 16];
        yield 'short form' => ['00000000000000ff', 255];
        yield 'short form, upper case' => ['00000000000000FF', 255];
        yield 'short form of digits only is hex' => ['0000000000000010', 16];
        yield 'largest short form' => ['7fffffffffffffff', \PHP_INT_MAX];
        yield 'decimal' => ['255', 255];
        yield 'decimal with spaces' => [' 42 ', 42];
        yield 'decimal with leading zeros' => ['0010', 10];
        yield 'eighteen digits' => ['999999999999999999', 999_999_999_999_999_999];
    }

    #[DataProvider('validIds')]
    public function testItParsesEveryForm(string $value, int $expected): void
    {
        self::assertSame($expected, ItemId::parse($value)?->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'zero in short form' => ['0000000000000000'];
        yield 'zero in long form' => ['tag:google.com,2005:reader/item/0000000000000000'];
        yield 'negative' => ['-5'];
        yield 'nineteen digits' => ['1000000000000000000'];
        yield 'short form above the largest int' => ['8000000000000000'];
        yield 'long form above the largest int' => ['tag:google.com,2005:reader/item/ffffffffffffffff'];
        yield 'short long form' => ['tag:google.com,2005:reader/item/ff'];
        yield 'long form with trailing text' => ['tag:google.com,2005:reader/item/00000000000000ffx'];
        yield 'long form with text before the digits' => ['tag:google.com,2005:reader/item/x00000000000000ff'];
        yield 'long form with seventeen digits' => ['tag:google.com,2005:reader/item/000000000000000ff'];
        yield 'fifteen hex digits' => ['00000000000000f'];
        yield 'seventeen hex digits' => ['000000000000000ff'];
        yield 'decimal with text' => ['12abc'];
        yield 'decimal with a newline' => ["12\nx"];
        yield 'hex with a newline' => ["00000000000000ff\n0"];
        yield 'other prefix' => ['tag:example.com,2005:reader/item/00000000000000ff'];
    }

    #[DataProvider('invalidIds')]
    public function testAnythingElseIsNull(string $value): void
    {
        self::assertNull(ItemId::parse($value));
    }
}
