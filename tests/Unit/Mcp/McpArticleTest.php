<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp;

use App\Article\Entity\Article;
use App\Mcp\McpArticle;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpArticle::class)]
final class McpArticleTest extends TestCase
{
    public function testBriefCarriesWhatAnAssistantCites(): void
    {
        $article = $this->article();
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-01T08:30:00+00:00'));
        $article->setSummary('Short.');
        $article->setKeywords(['A', 'B']);
        $article->setSentimentScore(-0.4567);

        self::assertSame([
            'id' => 7,
            'title' => 'Title',
            'source' => 'Source',
            'category' => 'tech',
            'published' => '2026-12-01T08:30:00+00:00',
            'url' => 'https://example.com/7',
            'summary' => 'Short.',
            'keywords' => ['A', 'B'],
            'sentiment' => -0.46,
        ], McpArticle::brief($article));
    }

    public function testBriefFallsBackToTheFetchTimeAndEmptyValues(): void
    {
        $article = new Article('Title', 'https://example.com/7', new Source('Source', 'https://example.com/feed', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable()), new \DateTimeImmutable('2026-11-30T10:00:00+00:00'));

        $brief = McpArticle::brief($article);

        self::assertSame(0, $brief['id']);
        self::assertSame('2026-11-30T10:00:00+00:00', $brief['published']);
        self::assertNull($brief['category']);
        self::assertSame([], $brief['keywords']);
        self::assertNull($brief['sentiment']);
    }

    public function testFullPrefersTheFetchedFullText(): void
    {
        $article = $this->article();
        $article->setContentText('Feed text.');
        $article->setContentFullText('Full text.');

        $full = McpArticle::full($article, true, false);

        self::assertSame('Full text.', $full['content']);
        self::assertFalse($full['truncated']);
        self::assertTrue($full['read']);
        self::assertFalse($full['bookmarked']);
        self::assertSame('Title', $full['title']);
    }

    public function testFullFallsBackToTheFeedText(): void
    {
        $article = $this->article();
        $article->setContentText('Feed text.');

        $full = McpArticle::full($article, false, true);

        self::assertSame('Feed text.', $full['content']);
        self::assertTrue($full['bookmarked']);
    }

    public function testFullWithoutTextHasNoContent(): void
    {
        $full = McpArticle::full($this->article(), false, false);

        self::assertNull($full['content']);
        self::assertFalse($full['truncated']);
    }

    public function testFullCutsLongTextsByCharacters(): void
    {
        $article = $this->article();
        $article->setContentFullText(str_repeat('ä', McpArticle::MAX_CONTENT_LENGTH) . 'öö');

        $full = McpArticle::full($article, false, false);

        self::assertSame(str_repeat('ä', McpArticle::MAX_CONTENT_LENGTH), $full['content']);
        self::assertTrue($full['truncated']);
    }

    public function testATextOfExactlyTheLimitStaysWhole(): void
    {
        $article = $this->article();
        $article->setContentFullText(str_repeat('ä', McpArticle::MAX_CONTENT_LENGTH));

        $full = McpArticle::full($article, false, false);

        self::assertSame(McpArticle::MAX_CONTENT_LENGTH, mb_strlen((string) $full['content']));
        self::assertFalse($full['truncated']);
    }

    private function article(): Article
    {
        $category = new Category('Tech', 'tech', 1, '#000000');
        $article = new Article('Title', 'https://example.com/7', new Source('Source', 'https://example.com/feed', $category, new \DateTimeImmutable()), new \DateTimeImmutable());
        $article->setCategory($category);
        new \ReflectionProperty(Article::class, 'id')->setValue($article, 7);

        return $article;
    }
}
