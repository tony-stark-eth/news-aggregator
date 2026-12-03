<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\ToolAnnotations;
use Psr\Clock\ClockInterface;

/**
 * Write tools for the caller's own article state: bookmarks and read marks, the same rows the app's buttons write.
 */
final readonly class ArticleStateTools
{
    public const int MAX_IDS = 50;

    public function __construct(
        private McpCaller $caller,
        private ArticleRepositoryInterface $articleRepository,
        private UserArticleBookmarkRepositoryInterface $bookmarkRepository,
        private UserArticleReadRepositoryInterface $readRepository,
        private ClockInterface $clock,
    ) {
    }

    #[McpTool(
        name: 'bookmark_article',
        title: 'Bookmark an article',
        description: 'Bookmarks an article for the user, or removes the bookmark with bookmarked=false. Calling it again changes nothing. Returns the id, the title, the bookmark state and whether it changed.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function bookmarkArticle(
        #[Schema(description: 'The id from search_articles or latest_articles.', minimum: 1)]
        int $id,
        #[Schema(description: 'true to bookmark, false to remove the bookmark.')]
        bool $bookmarked = true,
    ): TextContent {
        $user = $this->caller->user();
        $article = $this->articleRepository->findById($id);
        if (! $article instanceof Article) {
            throw new ToolCallException(\sprintf('There is no article with id %d.', $id));
        }

        $existing = $this->bookmarkRepository->findByUserAndArticle($user, $article);
        $changed = $bookmarked !== $existing instanceof UserArticleBookmark;
        if ($changed && $existing instanceof UserArticleBookmark) {
            $this->bookmarkRepository->remove($existing, true);
        } elseif ($changed) {
            $this->bookmarkRepository->save(new UserArticleBookmark($user, $article, $this->clock->now()), true);
        }

        return McpJson::text([
            'id' => $id,
            'title' => $article->getTitle(),
            'bookmarked' => $bookmarked,
            'changed' => $changed,
        ]);
    }

    /**
     * @param array<mixed> $ids
     */
    #[McpTool(
        name: 'mark_read',
        title: 'Mark articles read',
        description: 'Marks articles as read for the user, as opening them in the app does. Returns the ids marked now, the ids that were already read and the ids that do not exist.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    )]
    public function markRead(
        #[Schema(description: 'Article ids from search_articles or latest_articles.', items: [
            'type' => 'integer',
        ], minItems: 1, maxItems: self::MAX_IDS)]
        array $ids,
    ): TextContent {
        $user = $this->caller->user();
        $ids = array_values(array_unique(array_filter($ids, \is_int(...))));
        if ($ids === []) {
            throw new ToolCallException('Give at least one article id.');
        }

        if (\count($ids) > self::MAX_IDS) {
            throw new ToolCallException(\sprintf('At most %d ids per call.', self::MAX_IDS));
        }

        $alreadyRead = $this->readRepository->findReadArticleIdsForUser($user, $ids);
        $found = [];
        $marked = [];
        foreach ($this->articleRepository->findByIds($ids) as $article) {
            $id = (int) $article->getId();
            $found[$id] = true;
            if (! isset($alreadyRead[$id])) {
                $this->readRepository->save(new UserArticleRead($user, $article, $this->clock->now()));
                $marked[] = $id;
            }
        }

        if ($marked !== []) {
            $this->readRepository->flush();
        }

        return McpJson::text([
            'marked' => $marked,
            'alreadyRead' => array_values(array_filter($ids, static fn (int $id): bool => isset($found[$id], $alreadyRead[$id]))),
            'unknown' => array_values(array_filter($ids, static fn (int $id): bool => ! isset($found[$id]))),
        ]);
    }
}
