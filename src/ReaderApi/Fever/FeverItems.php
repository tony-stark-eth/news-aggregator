<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\ItemHtml;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;

/**
 * Fever items (articles, at most 50 a call) and the id lists, all without the articles the user's mute rules hide.
 */
final readonly class FeverItems
{
    public function __construct(
        private ReaderArticleRepositoryInterface $readerRepository,
        private ArticleRepositoryInterface $articleRepository,
        private UserArticleReadRepositoryInterface $readRepository,
        private UserArticleBookmarkRepositoryInterface $bookmarkRepository,
        private ItemHtml $html,
    ) {
    }

    /**
     * @return array{items: list<array<string, int|string>>, total_items: int}
     */
    public function items(User $user, FeverCall $call): array
    {
        $articles = $this->select($user, $call);
        $ids = array_map(static fn (Article $article): int => (int) $article->getId(), $articles);
        $read = $this->readRepository->findReadArticleIdsForUser($user, $ids);
        $saved = $this->bookmarkRepository->getBookmarkedArticleIds($user, $ids);

        return [
            'items' => array_map(fn (Article $article): array => $this->item($article, $read, $saved), $articles),
            'total_items' => $this->readerRepository->countVisible($user),
        ];
    }

    public function unreadIds(User $user): string
    {
        return implode(',', $this->readerRepository->findUnreadIds($user));
    }

    public function savedIds(User $user): string
    {
        return implode(',', $this->readerRepository->findSavedIds($user));
    }

    /**
     * @return list<Article>
     */
    private function select(User $user, FeverCall $call): array
    {
        if ($call->sinceId !== null) {
            return $this->readerRepository->findAfter($user, $call->sinceId, FeverCall::MAX_ITEMS);
        }

        if ($call->maxId !== null || $call->withIds === []) {
            return $this->readerRepository->findBefore($user, $call->maxId ?? 0, FeverCall::MAX_ITEMS);
        }

        $found = [];
        foreach ($this->articleRepository->findByIds($call->withIds, $user) as $article) {
            $found[(int) $article->getId()] = $article;
        }

        return array_values(array_filter(array_map(static fn (int $id): ?Article => $found[$id] ?? null, $call->withIds)));
    }

    /**
     * @param array<int, true> $read
     * @param array<int, true> $saved
     *
     * @return array<string, int|string>
     */
    private function item(Article $article, array $read, array $saved): array
    {
        $id = (int) $article->getId();

        return [
            'id' => $id,
            'feed_id' => (int) $article->getSource()->getId(),
            'title' => $article->getTitle(),
            'author' => '',
            'html' => $this->html->render($article),
            'url' => $article->getUrl(),
            'is_saved' => isset($saved[$id]) ? 1 : 0,
            'is_read' => isset($read[$id]) ? 1 : 0,
            'created_on_time' => ($article->getPublishedAt() ?? $article->getFetchedAt())->getTimestamp(),
        ];
    }
}
