<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Feed;

use App\Article\Entity\Article;
use App\Article\Feed\JsonFeedBuilder;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonFeedBuilder::class)]
final class JsonFeedBuilderTest extends TestCase
{
    public function testAnEnrichedArticleCarriesSummaryTagsAndExtension(): void
    {
        $category = new Category('Tech', 'tech', 1, '#3B82F6');
        $source = new Source('Heise', 'https://example.com/heise.xml', $category, new \DateTimeImmutable('2026-12-03 08:00:00'));
        $article = new Article('Chip news', 'https://example.com/chip', $source, new \DateTimeImmutable('2026-12-03 08:30:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, 42);
        $article->setCategory($category);
        $article->setSummary('A new chip.');
        $article->setKeywords(['TSMC', 'Chips']);
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 08:15:00+00:00'));
        $article->setScore(0.87654);
        $article->setSentimentScore(-0.456);

        $feed = new JsonFeedBuilder()->build([$article], 'News Aggregator', 'https://news.example/', 'https://news.example/feeds/articles.json');

        self::assertSame([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => 'News Aggregator',
            'home_page_url' => 'https://news.example/',
            'feed_url' => 'https://news.example/feeds/articles.json',
            'items' => [[
                'id' => '42',
                'url' => 'https://example.com/chip',
                'title' => 'Chip news',
                'content_text' => 'A new chip.',
                'date_published' => '2026-12-03T08:15:00+00:00',
                'authors' => [[
                    'name' => 'Heise',
                ]],
                '_news_aggregator' => [
                    'about' => 'https://github.com/tony-stark-eth/news-aggregator',
                    'source' => 'Heise',
                    'category' => 'tech',
                    'score' => 0.877,
                    'sentiment' => -0.46,
                ],
                'summary' => 'A new chip.',
                'tags' => ['TSMC', 'Chips'],
            ]],
        ], $feed);
    }

    public function testABareArticleFallsBackToTitleAndFetchTime(): void
    {
        $source = new Source('Plain', 'https://example.com/plain.xml', new Category('News', 'news', 1, '#000000'), new \DateTimeImmutable());
        $article = new Article('Bare', 'https://example.com/bare', $source, new \DateTimeImmutable('2026-12-03 07:00:00+00:00'));
        $article->setSummary('');

        $items = new JsonFeedBuilder()->build([$article], 't', 'h', 'f')['items'];

        self::assertIsArray($items);
        self::assertSame([
            'id' => '',
            'url' => 'https://example.com/bare',
            'title' => 'Bare',
            'content_text' => 'Bare',
            'date_published' => '2026-12-03T07:00:00+00:00',
            'authors' => [[
                'name' => 'Plain',
            ]],
            '_news_aggregator' => [
                'about' => 'https://github.com/tony-stark-eth/news-aggregator',
                'source' => 'Plain',
                'category' => null,
                'score' => null,
                'sentiment' => null,
            ],
        ], $items[0]);
    }
}
