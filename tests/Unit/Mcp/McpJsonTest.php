<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp;

use App\Mcp\McpJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpJson::class)]
final class McpJsonTest extends TestCase
{
    public function testTheJsonIsCompactAndKeepsSlashesAndLetters(): void
    {
        $content = McpJson::text([
            'url' => 'https://x.y/z',
            'title' => 'Über',
            'list' => [1, 2],
        ]);

        self::assertSame('{"url":"https://x.y/z","title":"Über","list":[1,2]}', $content->text);
    }

    public function testInvalidUtf8IsSubstitutedInsteadOfFailing(): void
    {
        self::assertSame("[\"a\u{FFFD}b\"]", McpJson::text(["a\xFFb"])->text);
    }

    public function testAnEmptyListIsABracketPair(): void
    {
        self::assertSame('[]', McpJson::text([])->text);
    }

    public function testNullIsNull(): void
    {
        self::assertSame('null', McpJson::text(null)->text);
    }
}
