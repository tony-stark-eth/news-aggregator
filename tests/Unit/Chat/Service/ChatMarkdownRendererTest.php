<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Service;

use App\Chat\Service\ChatMarkdownRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChatMarkdownRenderer::class)]
final class ChatMarkdownRendererTest extends TestCase
{
    public function testLinksOpenInANewTabWithoutTheOpener(): void
    {
        self::assertSame(
            '<p>See <a rel="noopener noreferrer" target="_blank" href="https://example.com/a?x=1&amp;y=2">the report</a>.</p>',
            new ChatMarkdownRenderer()->render('See [the report](https://example.com/a?x=1&y=2).'),
        );
    }

    public function testListsParagraphsAndEmphasis(): void
    {
        $html = new ChatMarkdownRenderer()->render("Two things:\n\n- **Chips** are *short*\n- Prices rise\n\n1. First\n2. Second");

        self::assertSame(
            "<p>Two things:</p>\n<ul>\n<li><strong>Chips</strong> are <em>short</em></li>\n<li>Prices rise</li>\n</ul>\n<ol>\n<li>First</li>\n<li>Second</li>\n</ol>",
            $html,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsafeInput(): iterable
    {
        yield 'script tag' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'];
        yield 'inline html' => ['Hi <img src=x onerror=alert(1)>', '<p>Hi &lt;img src=x onerror=alert(1)&gt;</p>'];
        yield 'javascript link' => ['[click](javascript:alert(1))', '<p><a>click</a></p>'];
        yield 'image becomes a link' => ['![chart](https://example.com/c.png)', '<p><a rel="noopener noreferrer" target="_blank" href="https://example.com/c.png">chart</a></p>'];
        yield 'quotes in a title' => ['[a](https://example.com "x\" onclick=\"y")', '<p><a rel="noopener noreferrer" target="_blank" href="https://example.com" title="x&quot; onclick=&quot;y">a</a></p>'];
    }

    #[DataProvider('unsafeInput')]
    public function testUnsafeInputIsEscapedOrDropped(string $markdown, string $html): void
    {
        self::assertSame($html, new ChatMarkdownRenderer()->render($markdown));
    }

    public function testEmptyAnswerRendersNothing(): void
    {
        self::assertSame('', new ChatMarkdownRenderer()->render("  \n"));
    }
}
