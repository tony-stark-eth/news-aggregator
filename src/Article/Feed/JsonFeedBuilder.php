<?php

declare(strict_types=1);

namespace App\Article\Feed;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;

/**
 * Turns articles into a JSON Feed 1.1 document (https://www.jsonfeed.org/version/1.1/). Each item carries the
 * summary, the keywords as tags and an `_news_aggregator` extension with source, category, score and sentiment.
 */
final class JsonFeedBuilder
{
    public const string VERSION = 'https://jsonfeed.org/version/1.1';

    /**
     * @param list<Article> $articles
     *
     * @return array<string, mixed>
     */
    public function build(array $articles, string $title, string $homePageUrl, string $feedUrl): array
    {
        return [
            'version' => self::VERSION,
            'title' => $title,
            'home_page_url' => $homePageUrl,
            'feed_url' => $feedUrl,
            'items' => array_map($this->item(...), $articles),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Article $article): array
    {
        $category = $article->getCategory();
        $summary = $article->getSummary() ?? '';
        $item = [
            'id' => (string) $article->getId(),
            'url' => $article->getUrl(),
            'title' => $article->getTitle(),
            'content_text' => $summary !== '' ? $summary : $article->getTitle(),
            'date_published' => ($article->getPublishedAt() ?? $article->getFetchedAt())->format(\DATE_RFC3339),
            'authors' => [[
                'name' => $article->getSource()->getName(),
            ]],
            '_news_aggregator' => [
                'about' => 'https://github.com/tony-stark-eth/news-aggregator',
                'source' => $article->getSource()->getName(),
                'category' => $category instanceof Category ? $category->getSlug() : null,
                'score' => $article->getScore() === null ? null : round($article->getScore(), 3),
                'sentiment' => $article->getSentimentScore() === null ? null : round($article->getSentimentScore(), 2),
            ],
        ];

        if ($summary !== '') {
            $item['summary'] = $summary;
        }

        $keywords = $article->getKeywords() ?? [];
        if ($keywords !== []) {
            $item['tags'] = $keywords;
        }

        return $item;
    }
}
