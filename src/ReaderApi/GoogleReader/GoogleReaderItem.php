<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\ReaderApi\ItemHtml;

/**
 * One item of `stream/contents` and `stream/items/contents`. Times are the fetch time, `published` falls back to it.
 * The label is the source's category, as in `subscription/list`. Articles have no author, so `author` is left out.
 */
final readonly class GoogleReaderItem
{
    public function __construct(
        private ItemHtml $html,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Article $article, bool $read, bool $starred): array
    {
        $fetched = $article->getFetchedAt();
        $published = ($article->getPublishedAt() ?? $fetched)->getTimestamp();

        return [
            'id' => ItemId::of((int) $article->getId())->longForm(),
            'crawlTimeMsec' => $fetched->format('Uv'),
            'timestampUsec' => $fetched->format('Uu'),
            'published' => $published,
            'updated' => $published,
            'title' => $article->getTitle(),
            'canonical' => [[
                'href' => $article->getUrl(),
            ]],
            'alternate' => [[
                'href' => $article->getUrl(),
                'type' => 'text/html',
            ]],
            'categories' => $this->categories($article, $read, $starred),
            'origin' => $this->origin($article),
            'summary' => [
                'direction' => 'ltr',
                'content' => $this->html->render($article),
            ],
        ];
    }

    /**
     * @return array{streamId: string, title: string, htmlUrl: string}
     */
    private function origin(Article $article): array
    {
        $source = $article->getSource();

        return [
            'streamId' => StreamId::feed((int) $source->getId()),
            'title' => $source->getName(),
            'htmlUrl' => $source->getSiteUrl() ?? $source->getFeedUrl(),
        ];
    }

    /**
     * @return list<string>
     */
    private function categories(Article $article, bool $read, bool $starred): array
    {
        $categories = [StreamId::READING_LIST, StreamId::label($article->getSource()->getCategory()->getName())];
        if ($read) {
            $categories[] = StreamId::READ;
        }

        if ($starred) {
            $categories[] = StreamId::STARRED;
        }

        return $categories;
    }
}
