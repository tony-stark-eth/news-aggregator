<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Feed;

use App\Article\Entity\Article;
use App\Article\Feed\AtomFeedBuilder;
use App\Article\ValueObject\EnrichmentStatus;
use App\Shared\Entity\Category;
use App\Shared\Feed\AtomDocument;
use App\Source\Entity\Source;
use App\Tests\Support\AtomSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AtomFeedBuilder::class)]
#[CoversClass(AtomDocument::class)]
final class AtomFeedBuilderTest extends TestCase
{
    private const string FEED_URL = 'https://news.example/feeds/articles.atom';

    public function testAnEnrichedArticleCarriesSummaryCategoriesAndExtension(): void
    {
        $category = new Category('Tech', 'tech', 1, '#3B82F6');
        $article = $this->article(42, 'Chip news', $category);
        $article->setSummary('A new chip.');
        $article->setKeywords(['TSMC', 'Chips']);
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 08:15:00+00:00'));
        $article->setScore(0.87654);
        $article->setSentimentScore(-0.456);
        $article->setEnrichmentStatus(EnrichmentStatus::Pending);
        $article->completeEnrichment(new \DateTimeImmutable('2026-12-03 09:40:00+00:00'));

        $xml = $this->build([$article]);
        $xpath = $this->xpath($xml);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame(self::FEED_URL, $this->value($xpath, '/a:feed/a:id'));
        self::assertSame('News Aggregator', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('2026-12-03T09:40:00+00:00', $this->value($xpath, '/a:feed/a:updated'));
        self::assertSame(self::FEED_URL, $this->value($xpath, '/a:feed/a:link[@rel="self"]/@href'));
        self::assertSame('application/atom+xml', $this->value($xpath, '/a:feed/a:link[@rel="self"]/@type'));
        self::assertSame('https://news.example/', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertSame('News Aggregator', $this->value($xpath, '/a:feed/a:generator'));
        self::assertSame(AtomDocument::EXTENSION_NAMESPACE, $this->value($xpath, '/a:feed/a:generator/@uri'));

        self::assertSame('tag:news.example,2026:article/42', $this->value($xpath, '//a:entry/a:id'));
        self::assertSame('Chip news', $this->value($xpath, '//a:entry/a:title'));
        self::assertSame('text', $this->value($xpath, '//a:entry/a:title/@type'));
        self::assertSame('https://example.com/42', $this->value($xpath, '//a:entry/a:link[@rel="alternate"]/@href'));
        self::assertSame('2026-12-03T08:15:00+00:00', $this->value($xpath, '//a:entry/a:published'));
        self::assertSame('2026-12-03T09:40:00+00:00', $this->value($xpath, '//a:entry/a:updated'));
        self::assertSame('Heise', $this->value($xpath, '//a:entry/a:author/a:name'));
        self::assertSame('A new chip.', $this->value($xpath, '//a:entry/a:summary'));
        self::assertSame('text', $this->value($xpath, '//a:entry/a:summary/@type'));
        self::assertSame('Tech', $this->value($xpath, '//a:entry/a:category[@term="tech"]/@label'));
        self::assertSame(['tech', 'TSMC', 'Chips'], $this->values($xpath, '//a:entry/a:category/@term'));
        self::assertSame('Heise', $this->value($xpath, '//a:entry/na:source'));
        self::assertSame('0.877', $this->value($xpath, '//a:entry/na:score'));
        self::assertSame('-0.46', $this->value($xpath, '//a:entry/na:sentiment'));
        self::assertStringContainsString('<feed xmlns="http://www.w3.org/2005/Atom" xmlns:na="' . AtomDocument::EXTENSION_NAMESPACE . '">' . "\n  <id>", $xml);
        self::assertStringContainsString('<na:score>0.877</na:score>', $xml);
        self::assertSame(1, substr_count($xml, 'xmlns:na='));
    }

    public function testABareArticleFallsBackToTitleAndFetchTime(): void
    {
        $article = $this->article(7, 'Plain <news> & more', null);

        $xml = $this->build([$article]);
        $xpath = $this->xpath($xml);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('Plain <news> & more', $this->value($xpath, '//a:entry/a:summary'));
        self::assertSame('2026-12-03T08:30:00+00:00', $this->value($xpath, '//a:entry/a:published'));
        self::assertSame('2026-12-03T08:30:00+00:00', $this->value($xpath, '//a:entry/a:updated'));
        self::assertSame([], $this->values($xpath, '//a:entry/a:category'));
        self::assertSame([], $this->values($xpath, '//a:entry/na:score | //a:entry/na:sentiment'));
    }

    public function testTheFeedUpdatesWithItsNewestEntry(): void
    {
        $older = $this->article(1, 'Older', null);
        $newer = $this->article(2, 'Newer', null);
        $newer->setPublishedAt(new \DateTimeImmutable('2026-12-03 10:00:00+00:00'));

        $xpath = $this->xpath($this->build([$older, $newer]));

        self::assertSame('2026-12-03T10:00:00+00:00', $this->value($xpath, '/a:feed/a:updated'));
        self::assertSame(['Older', 'Newer'], $this->values($xpath, '//a:entry/a:title'));
    }

    public function testAnEmptyFeedIsValidAndUpdatedNow(): void
    {
        $xml = $this->build([]);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('2026-12-03T12:00:00+00:00', $this->value($this->xpath($xml), '/a:feed/a:updated'));
    }

    public function testAFeedUrlWithoutHostStillGivesTagIds(): void
    {
        $xml = new AtomFeedBuilder()->build([$this->article(3, 'Local', null)], 'News Aggregator', '/', '/feeds/articles.atom', new \DateTimeImmutable());

        self::assertSame('tag:localhost,2026:article/3', $this->value($this->xpath($xml), '//a:entry/a:id'));
    }

    /**
     * @param list<Article> $articles
     */
    private function build(array $articles): string
    {
        return new AtomFeedBuilder()->build(
            $articles,
            'News Aggregator',
            'https://news.example/',
            self::FEED_URL,
            new \DateTimeImmutable('2026-12-03 12:00:00+00:00'),
        );
    }

    private function article(int $id, string $title, ?Category $category): Article
    {
        $source = new Source('Heise', 'https://example.com/heise.xml', $category ?? new Category('Misc', 'misc', 9, '#000000'), new \DateTimeImmutable('2026-12-03 08:00:00'));
        $article = new Article($title, 'https://example.com/' . $id, $source, new \DateTimeImmutable('2026-12-03 08:30:00+00:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
        if ($category instanceof Category) {
            $article->setCategory($category);
        }

        return $article;
    }

    private function xpath(string $xml): \DOMXPath
    {
        self::assertNotSame('', $xml);
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($xml));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('a', AtomDocument::NAMESPACE);
        $xpath->registerNamespace('na', AtomDocument::EXTENSION_NAMESPACE);

        return $xpath;
    }

    private function value(\DOMXPath $xpath, string $query): ?string
    {
        return $this->values($xpath, $query)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function values(\DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        self::assertInstanceOf(\DOMNodeList::class, $nodes);
        $values = [];
        foreach ($nodes as $node) {
            $values[] = $node->nodeValue ?? '';
        }

        return $values;
    }
}
