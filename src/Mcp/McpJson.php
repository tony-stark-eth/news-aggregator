<?php

declare(strict_types=1);

namespace App\Mcp;

use Mcp\Schema\Content\TextContent;

/**
 * A tool result as compact JSON (the SDK would pretty-print arrays): slashes and non-ASCII letters stay as they are.
 */
final class McpJson
{
    public static function text(mixed $data): TextContent
    {
        return new TextContent(json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
