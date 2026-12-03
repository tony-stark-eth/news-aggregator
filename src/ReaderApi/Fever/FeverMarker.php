<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\ReaderApi\ValueObject\ReadBefore;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Fever writes: an item read, unread, saved (bookmarked) or unsaved, and a feed or group read up to `before`. Only
 * the user's own read marks and bookmarks change, the same rows the app's buttons write.
 */
final readonly class FeverMarker
{
    /**
     * Group 0 is every feed ("Kindling"), group -1 the "Sparks", which this server has none of.
     */
    public const int ALL_GROUPS = 0;

    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private ReaderArticleRepositoryInterface $readerRepository,
        private UserArticleReadRepositoryInterface $readRepository,
        private UserArticleBookmarkRepositoryInterface $bookmarkRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return string|null the id list the answer should carry: `unread_item_ids` or `saved_item_ids`
     */
    public function mark(User $user, FeverMark $mark): ?string
    {
        if ($mark->type === 'item') {
            return $this->markItem($user, $mark);
        }

        $scope = $mark->as === 'read' ? $this->scope($mark) : null;
        if (! $scope instanceof ReadBefore) {
            return null;
        }

        $this->readerRepository->markReadBefore($user, $scope, $this->clock->now());

        return 'unread_item_ids';
    }

    private function markItem(User $user, FeverMark $mark): ?string
    {
        $article = $this->articleRepository->findById($mark->id);
        if (! $article instanceof Article) {
            return null;
        }

        return match ($mark->as) {
            'read', 'unread' => $this->setRead($user, $article, $mark->as === 'read'),
            'saved', 'unsaved' => $this->setSaved($user, $article, $mark->as === 'saved'),
            default => null,
        };
    }

    private function setRead(User $user, Article $article, bool $read): string
    {
        $existing = $this->readRepository->findByUserAndArticle($user, $article);
        if ($read && ! $existing instanceof UserArticleRead) {
            $this->readRepository->save(new UserArticleRead($user, $article, $this->clock->now()), flush: true);
        } elseif (! $read && $existing instanceof UserArticleRead) {
            $this->readRepository->remove($existing, flush: true);
        }

        return 'unread_item_ids';
    }

    private function setSaved(User $user, Article $article, bool $saved): string
    {
        $existing = $this->bookmarkRepository->findByUserAndArticle($user, $article);
        if ($saved && ! $existing instanceof UserArticleBookmark) {
            $this->bookmarkRepository->save(new UserArticleBookmark($user, $article, $this->clock->now()), flush: true);
        } elseif (! $saved && $existing instanceof UserArticleBookmark) {
            $this->bookmarkRepository->remove($existing, flush: true);
        }

        return 'saved_item_ids';
    }

    private function scope(FeverMark $mark): ?ReadBefore
    {
        $before = $mark->before === null
            ? $this->clock->now()
            : new \DateTimeImmutable('@' . $mark->before)->setTimezone($this->clock->now()->getTimezone());

        return match (true) {
            $mark->type === 'feed' && $mark->id > 0 => ReadBefore::source($mark->id, $before),
            $mark->type === 'group' && $mark->id === self::ALL_GROUPS => ReadBefore::all($before),
            $mark->type === 'group' && $mark->id > 0 => ReadBefore::category($mark->id, $before),
            default => null,
        };
    }
}
