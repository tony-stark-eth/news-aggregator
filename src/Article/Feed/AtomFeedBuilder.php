<?php

declare(strict_types=1);

namespace App\Article\Feed;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;

/**
 * Turns articles into an Atom 1.0 document (RFC 4287) with the same content as JsonFeedBuilder: the summary, the
 * category and keywords as atom:category, and source, score and sentiment in the `na:` extension namespace.
 */
final class AtomFeedBuilder
{
    public const string NAMESPACE = 'http://www.w3.org/2005/Atom';

    public const string EXTENSION_NAMESPACE = 'https://github.com/tony-stark-eth/news-aggregator';

    private const string TAG_DATE = '2026';

    /**
     * @param list<Article> $articles
     */
    public function build(array $articles, string $title, string $homePageUrl, string $feedUrl, \DateTimeImmutable $now): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $feed = $document->createElementNS(self::NAMESPACE, 'feed');
        \assert($feed instanceof \DOMElement);
        $feed->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:na', self::EXTENSION_NAMESPACE);
        $document->appendChild($feed);

        $this->text($feed, 'id', $feedUrl);
        $this->text($feed, 'title', $title)->setAttribute('type', 'text');
        $this->text($feed, 'updated', $this->lastUpdate($articles, $now)->format(\DATE_RFC3339));
        $this->link($feed, 'self', $feedUrl);
        $this->link($feed, 'alternate', $homePageUrl);
        $generator = $this->text($feed, 'generator', 'News Aggregator');
        $generator->setAttribute('uri', self::EXTENSION_NAMESPACE);

        $authority = parse_url($feedUrl, \PHP_URL_HOST);
        foreach ($articles as $article) {
            $this->entry($feed, $article, \is_string($authority) ? $authority : 'localhost');
        }

        return (string) $document->saveXML();
    }

    /**
     * @param list<Article> $articles
     */
    private function lastUpdate(array $articles, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $updates = array_map($this->updated(...), $articles);

        return $updates === [] ? $now : max($updates);
    }

    private function entry(\DOMElement $feed, Article $article, string $authority): void
    {
        $entry = $this->element($feed, 'entry');
        $summary = $article->getSummary() ?? '';

        $this->text($entry, 'id', \sprintf('tag:%s,%s:article/%d', $authority, self::TAG_DATE, (int) $article->getId()));
        $this->text($entry, 'title', $article->getTitle())->setAttribute('type', 'text');
        $this->link($entry, 'alternate', $article->getUrl());
        $this->text($entry, 'published', ($article->getPublishedAt() ?? $article->getFetchedAt())->format(\DATE_RFC3339));
        $this->text($entry, 'updated', $this->updated($article)->format(\DATE_RFC3339));
        $this->text($this->element($entry, 'author'), 'name', $article->getSource()->getName());
        $this->text($entry, 'summary', $summary !== '' ? $summary : $article->getTitle())->setAttribute('type', 'text');

        $category = $article->getCategory();
        if ($category instanceof Category) {
            $element = $this->element($entry, 'category');
            $element->setAttribute('term', $category->getSlug());
            $element->setAttribute('label', $category->getName());
        }

        foreach ($article->getKeywords() ?? [] as $keyword) {
            $this->element($entry, 'category')->setAttribute('term', $keyword);
        }

        $this->extension($entry, 'source', $article->getSource()->getName());
        $score = $article->getScore();
        if ($score !== null) {
            $this->extension($entry, 'score', (string) round($score, 3));
        }

        $sentiment = $article->getSentimentScore();
        if ($sentiment !== null) {
            $this->extension($entry, 'sentiment', (string) round($sentiment, 2));
        }
    }

    /**
     * An article changes after the fetch when the AI enrichment rewrites summary and keywords.
     */
    private function updated(Article $article): \DateTimeImmutable
    {
        return max($article->getEnrichedAt() ?? $article->getFetchedAt(), $article->getPublishedAt() ?? $article->getFetchedAt());
    }

    private function element(\DOMElement $parent, string $name): \DOMElement
    {
        $document = $parent->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $element = $document->createElementNS(self::NAMESPACE, $name);
        \assert($element instanceof \DOMElement);
        $parent->appendChild($element);

        return $element;
    }

    private function text(\DOMElement $parent, string $name, string $value): \DOMElement
    {
        $element = $this->element($parent, $name);
        $element->textContent = $value;

        return $element;
    }

    private function link(\DOMElement $parent, string $rel, string $href): void
    {
        $link = $this->element($parent, 'link');
        $link->setAttribute('rel', $rel);
        $link->setAttribute('href', $href);
        if ($rel === 'self') {
            $link->setAttribute('type', 'application/atom+xml');
        }
    }

    private function extension(\DOMElement $entry, string $name, string $value): void
    {
        $document = $entry->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $element = $document->createElementNS(self::EXTENSION_NAMESPACE, 'na:' . $name);
        \assert($element instanceof \DOMElement);
        $element->textContent = $value;
        $entry->appendChild($element);
    }
}
