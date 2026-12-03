<?php

declare(strict_types=1);

namespace App\Chat\Mercure;

interface ChatStreamPublisherInterface
{
    public function publishStatus(string $conversationId, string $text): void;

    public function publishToken(string $conversationId, string $text): void;

    /**
     * The answer is complete: its sources and its Markdown rendered as HTML (`ChatMarkdownRendererInterface`).
     *
     * @param list<array{id: int, title: string, summary: string|null, url: string, searchSource?: string, ...}> $citedArticles
     */
    public function publishDone(string $conversationId, array $citedArticles, string $html): void;

    public function publishError(string $conversationId, string $message): void;
}
