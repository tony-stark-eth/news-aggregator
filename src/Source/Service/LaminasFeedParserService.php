<?php

declare(strict_types=1);

namespace App\Source\Service;

use Laminas\Feed\Reader\Entry\EntryInterface;
use Laminas\Feed\Reader\Reader;

final readonly class LaminasFeedParserService implements FeedParserServiceInterface
{
    public function parse(string $feedContent): FeedItemCollection
    {
        $feed = Reader::importString($feedContent);
        $items = [];

        foreach ($feed as $entry) {
            $item = $this->toFeedItem($entry);
            if ($item instanceof FeedItem) {
                $items[] = $item;
            }
        }

        return new FeedItemCollection($items);
    }

    private function toFeedItem(EntryInterface $entry): ?FeedItem
    {
        $title = $this->nonEmptyString($entry->getTitle());
        $url = $this->nonEmptyString($entry->getLink());

        if ($title === null) {
            return null;
        }
        if ($url === null) {
            return null;
        }

        $contentRaw = $this->resolveContent($entry);

        return new FeedItem(
            title: $title,
            url: $url,
            contentRaw: $contentRaw,
            contentText: $contentRaw !== null ? $this->stripHtml($contentRaw) : null,
            publishedAt: $this->resolvePublishedAt($entry),
        );
    }

    /**
     * Laminas documents getTitle()/getLink() as string, but entries without them return null.
     */
    private function nonEmptyString(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private function resolveContent(EntryInterface $entry): ?string
    {
        $contentRaw = $entry->getContent();
        if ($contentRaw === '') {
            $contentRaw = $entry->getDescription();
        }

        return $contentRaw !== '' ? $contentRaw : null;
    }

    private function resolvePublishedAt(EntryInterface $entry): ?\DateTimeImmutable
    {
        $dateModified = $entry->getDateModified();

        return $dateModified instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($dateModified)
            : null;
    }

    private function stripHtml(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return trim($text);
    }
}
