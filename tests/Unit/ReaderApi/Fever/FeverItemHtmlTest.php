<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\Article\Entity\Article;
use App\ReaderApi\Fever\FeverItemHtml;
use App\Shared\Entity\Category;
use App\Shared\ValueObject\EnrichmentMethod;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

#[CoversClass(FeverItemHtml::class)]
final class FeverItemHtmlTest extends TestCase
{
    private FeverItemHtml $html;

    protected function setUp(): void
    {
        // The configuration of html_sanitizer.sanitizer.app.fulltext_sanitizer
        $this->html = new FeverItemHtml(new HtmlSanitizer(
            new HtmlSanitizerConfig()->allowSafeElements()->dropElement('script')->dropElement('iframe')->withMaxInputLength(1_000_000),
        ));
    }

    public function testTheAiSummaryComesFirstThenTheFullText(): void
    {
        $article = $this->article();
        $article->setSummary(' Über <b>bold</b> & more ');
        $article->setEnrichmentMethod(EnrichmentMethod::Ai);
        $article->setContentFullHtml('<p>Full text</p>');
        $article->setContentRaw('<p>Feed text</p>');
        $article->setContentText('Plain text');

        self::assertSame(
            '<p><strong>AI summary:</strong> Über &lt;b&gt;bold&lt;/b&gt; &amp; more</p><hr /><p>Full text</p>',
            $this->html->render($article),
        );
    }

    public function testARuleBasedSummaryIsLeftOut(): void
    {
        $article = $this->article();
        $article->setSummary('The first sentence.');
        $article->setEnrichmentMethod(EnrichmentMethod::RuleBased);
        $article->setContentRaw('<p>The first sentence.</p>');

        self::assertSame('<p>The first sentence.</p>', $this->html->render($article));
    }

    public function testABlankAiSummaryIsLeftOut(): void
    {
        $article = $this->article();
        $article->setSummary('   ');
        $article->setEnrichmentMethod(EnrichmentMethod::Ai);
        $article->setContentRaw('<p>Feed text</p>');

        self::assertSame('<p>Feed text</p>', $this->html->render($article));
    }

    public function testWithoutFullTextTheFeedContentIsSanitized(): void
    {
        $article = $this->article();
        $article->setContentFullHtml("  \n ");
        $article->setContentRaw('<p onclick="steal()">Feed text</p><script>alert(1)</script><iframe src="https://evil.example"></iframe>');

        self::assertSame('<p>Feed text</p>', $this->html->render($article));
    }

    public function testWithoutHtmlThePlainTextBecomesParagraphs(): void
    {
        $article = $this->article();
        $article->setContentRaw(' ');
        $article->setContentText("First <line>\n\n  Second & last  \n");

        self::assertSame('<p>First &lt;line&gt;</p><p>Second &amp; last</p>', $this->html->render($article));
    }

    public function testWithoutAnyContentTheHtmlIsEmpty(): void
    {
        self::assertSame('', $this->html->render($this->article()));
    }

    private function article(): Article
    {
        $source = new Source('Feed', 'https://example.com/feed.xml', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-03'));

        return new Article('Title', 'https://example.com/a', $source, new \DateTimeImmutable('2026-12-03'));
    }
}
