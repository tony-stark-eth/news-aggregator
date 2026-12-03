<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\ReaderApi\GoogleReader\GoogleReaderItem;
use App\ReaderApi\ItemHtml;
use App\Shared\Entity\Category;
use App\Shared\ValueObject\EnrichmentMethod;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

#[CoversClass(GoogleReaderItem::class)]
final class GoogleReaderItemTest extends TestCase
{
    private GoogleReaderItem $item;

    private Source $source;

    protected function setUp(): void
    {
        $this->item = new GoogleReaderItem(new ItemHtml(new HtmlSanitizer(new HtmlSanitizerConfig()->allowSafeElements())));
        $this->source = new Source('Tech Feed', 'https://example.com/feed.xml', new Category('Tech News', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Source::class, 'id')->setValue($this->source, 8);
    }

    public function testAnUnreadItemWithAllItsParts(): void
    {
        $article = $this->article(255, '2026-12-03 08:00:00+00:00');
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-02 10:00:00+00:00'));
        $article->setSummary('What the AI says.');
        $article->setEnrichmentMethod(EnrichmentMethod::Ai);
        $article->setContentRaw('<p>Feed text</p><script>x</script>');
        $this->source->setSiteUrl('https://example.com');

        self::assertSame([
            'id' => 'tag:google.com,2005:reader/item/00000000000000ff',
            'crawlTimeMsec' => '1796284800000',
            'timestampUsec' => '1796284800000000',
            'published' => 1796205600,
            'updated' => 1796205600,
            'title' => 'Title 255',
            'canonical' => [[
                'href' => 'https://example.com/a/255',
            ]],
            'alternate' => [[
                'href' => 'https://example.com/a/255',
                'type' => 'text/html',
            ]],
            'categories' => ['user/-/state/com.google/reading-list', 'user/-/label/Tech News'],
            'origin' => [
                'streamId' => 'feed/8',
                'title' => 'Tech Feed',
                'htmlUrl' => 'https://example.com',
            ],
            'summary' => [
                'direction' => 'ltr',
                'content' => '<p><strong>AI summary:</strong> What the AI says.</p><hr /><p>Feed text</p>',
            ],
        ], $this->item->build($article, false, false));
    }

    public function testReadAndStarredAreCategoriesAndPublishedFallsBackToTheFetchTime(): void
    {
        $item = $this->item->build($this->article(7, '2026-12-03 08:00:00+00:00'), true, true);

        self::assertSame([
            'user/-/state/com.google/reading-list',
            'user/-/label/Tech News',
            'user/-/state/com.google/read',
            'user/-/state/com.google/starred',
        ], $item['categories']);
        self::assertSame(1796284800, $item['published']);
        self::assertSame(1796284800, $item['updated']);
        self::assertSame([
            'streamId' => 'feed/8',
            'title' => 'Tech Feed',
            'htmlUrl' => 'https://example.com/feed.xml',
        ], $item['origin'], 'without a site the feed');
    }

    public function testOnlyReadOrOnlyStarred(): void
    {
        self::assertSame(
            ['user/-/state/com.google/reading-list', 'user/-/label/Tech News', 'user/-/state/com.google/read'],
            $this->item->build($this->article(7, '2026-12-03 08:00:00+00:00'), true, false)['categories'],
        );
        self::assertSame(
            ['user/-/state/com.google/reading-list', 'user/-/label/Tech News', 'user/-/state/com.google/starred'],
            $this->item->build($this->article(7, '2026-12-03 08:00:00+00:00'), false, true)['categories'],
        );
    }

    private function article(int $id, string $fetchedAt): Article
    {
        $article = new Article('Title ' . $id, 'https://example.com/a/' . $id, $this->source, new \DateTimeImmutable($fetchedAt));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
