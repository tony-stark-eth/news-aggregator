<?php

declare(strict_types=1);

namespace App\Shared\Feed;

/**
 * An Atom 1.0 document (RFC 4287) under construction: the feed head on creation, then one `entry()` per item. Entry
 * ids are tag URIs on the feed URL's host (`tag:<host>,2026:<kind>/<id>`); extension elements use the `na:`
 * namespace. The article, alert and digest feeds (docs/todo/package-11-outgoing-feeds.md) share it.
 */
final readonly class AtomDocument
{
    public const string NAMESPACE = 'http://www.w3.org/2005/Atom';

    public const string EXTENSION_NAMESPACE = 'https://github.com/tony-stark-eth/news-aggregator';

    private const string TAG_DATE = '2026';

    private function __construct(
        private \DOMDocument $document,
        private \DOMElement $feed,
        private string $authority,
    ) {
    }

    public static function create(string $title, string $homePageUrl, string $feedUrl, \DateTimeImmutable $updated): self
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $feed = $document->createElementNS(self::NAMESPACE, 'feed');
        \assert($feed instanceof \DOMElement);
        $feed->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:na', self::EXTENSION_NAMESPACE);
        $document->appendChild($feed);

        $host = parse_url($feedUrl, \PHP_URL_HOST);
        $atom = new self($document, $feed, \is_string($host) ? $host : 'localhost');
        $atom->text($feed, 'id', $feedUrl);
        $atom->text($feed, 'title', $title)->setAttribute('type', 'text');
        $atom->text($feed, 'updated', $updated->format(\DATE_RFC3339));
        $atom->link($feed, 'self', $feedUrl);
        $atom->link($feed, 'alternate', $homePageUrl);
        $atom->text($feed, 'generator', 'News Aggregator')->setAttribute('uri', self::EXTENSION_NAMESPACE);

        return $atom;
    }

    /**
     * A new entry with its id (`tag:<host>,2026:<kind>/<id>`).
     */
    public function entry(string $kind, int $id): \DOMElement
    {
        $entry = $this->element($this->feed, 'entry');
        $this->text($entry, 'id', \sprintf('tag:%s,%s:%s/%d', $this->authority, self::TAG_DATE, $kind, $id));

        return $entry;
    }

    public function element(\DOMElement $parent, string $name): \DOMElement
    {
        $element = $this->document->createElementNS(self::NAMESPACE, $name);
        \assert($element instanceof \DOMElement);
        $parent->appendChild($element);

        return $element;
    }

    public function text(\DOMElement $parent, string $name, string $value): \DOMElement
    {
        $element = $this->element($parent, $name);
        $element->textContent = $value;

        return $element;
    }

    public function link(\DOMElement $parent, string $rel, string $href): void
    {
        $link = $this->element($parent, 'link');
        $link->setAttribute('rel', $rel);
        $link->setAttribute('href', $href);
        if ($rel === 'self') {
            $link->setAttribute('type', 'application/atom+xml');
        }
    }

    public function date(\DOMElement $parent, string $name, \DateTimeImmutable $date): void
    {
        $this->text($parent, $name, $date->format(\DATE_RFC3339));
    }

    public function category(\DOMElement $entry, string $term, ?string $label = null): void
    {
        $category = $this->element($entry, 'category');
        $category->setAttribute('term', $term);
        if ($label !== null) {
            $category->setAttribute('label', $label);
        }
    }

    public function extension(\DOMElement $entry, string $name, string $value): void
    {
        $element = $this->document->createElementNS(self::EXTENSION_NAMESPACE, 'na:' . $name);
        \assert($element instanceof \DOMElement);
        $element->textContent = $value;
        $entry->appendChild($element);
    }

    public function toXml(): string
    {
        return (string) $this->document->saveXML();
    }
}
