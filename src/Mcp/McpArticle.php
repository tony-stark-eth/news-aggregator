<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Article\Entity\Article;

/**
 * An article as the MCP tools return it (docs/todo/package-13-mcp-server.md): compact, so an assistant can cite it
 * and ask `get_article` for the text.
 */
final class McpArticle
{
    /**
     * Characters of text `get_article` returns at most; longer texts are cut and marked `truncated`.
     */
    public const int MAX_CONTENT_LENGTH = 20000;

    /**
     * @return array{id: int, title: string, source: string, category: string|null, published: string, url: string, summary: string|null, keywords: list<string>, sentiment: float|null}
     */
    public static function brief(Article $article): array
    {
        $sentiment = $article->getSentimentScore();

        return [
            'id' => (int) $article->getId(),
            'title' => $article->getTitle(),
            'source' => $article->getSource()->getName(),
            'category' => $article->getCategory()?->getSlug(),
            'published' => ($article->getPublishedAt() ?? $article->getFetchedAt())->format(\DATE_ATOM),
            'url' => $article->getUrl(),
            'summary' => $article->getSummary(),
            'keywords' => $article->getKeywords() ?? [],
            'sentiment' => $sentiment === null ? null : round($sentiment, 2),
        ];
    }

    /**
     * The brief plus the text (full text when fetched, else the feed's text) and the user's state.
     *
     * @return array{id: int, title: string, source: string, category: string|null, published: string, url: string, summary: string|null, keywords: list<string>, sentiment: float|null, read: bool, bookmarked: bool, content: string|null, truncated: bool}
     */
    public static function full(Article $article, bool $read, bool $bookmarked): array
    {
        $content = $article->getContentFullText() ?? $article->getContentText();
        $truncated = $content !== null && mb_strlen($content) > self::MAX_CONTENT_LENGTH;

        return [
            ...self::brief($article),
            'read' => $read,
            'bookmarked' => $bookmarked,
            'content' => $truncated ? mb_substr($content, 0, self::MAX_CONTENT_LENGTH) : $content,
            'truncated' => $truncated,
        ];
    }
}
