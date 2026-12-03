<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * `edit-tag`: sets read and starred (bookmarked) on the items the user can see (mute rules apply, unknown ids are
 * skipped). Only the user's own read marks and bookmarks change, the same rows the app's buttons write; one flush per
 * batch.
 */
final readonly class GoogleReaderMarker
{
    /**
     * Ids per query; NetNewsWire sends up to 1000 per call, Read You 500.
     */
    public const int BATCH = 1000;

    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private UserArticleReadRepositoryInterface $readRepository,
        private UserArticleBookmarkRepositoryInterface $bookmarkRepository,
        private ClockInterface $clock,
    ) {
    }

    public function editTag(User $user, EditTag $edit): void
    {
        if ($edit->changesNothing()) {
            return;
        }

        foreach (array_chunk($edit->itemIds, self::BATCH) as $ids) {
            $articles = $this->articleRepository->findByIds($ids, $user);
            if ($edit->read !== null) {
                $this->setRead($user, $articles, $edit->read);
            }

            if ($edit->starred !== null) {
                $this->setStarred($user, $articles, $edit->starred);
            }
        }
    }

    /**
     * @param list<Article> $articles
     */
    private function setRead(User $user, array $articles, bool $read): void
    {
        $known = $this->readRepository->findReadArticleIdsForUser($user, $this->ids($articles));
        foreach ($articles as $article) {
            $isRead = isset($known[(int) $article->getId()]);
            if ($read && ! $isRead) {
                $this->readRepository->save(new UserArticleRead($user, $article, $this->clock->now()));
            } elseif (! $read && $isRead) {
                $this->removeRead($user, $article);
            }
        }

        $this->readRepository->flush();
    }

    /**
     * @param list<Article> $articles
     */
    private function setStarred(User $user, array $articles, bool $starred): void
    {
        $known = $this->bookmarkRepository->getBookmarkedArticleIds($user, $this->ids($articles));
        foreach ($articles as $article) {
            $isStarred = isset($known[(int) $article->getId()]);
            if ($starred && ! $isStarred) {
                $this->bookmarkRepository->save(new UserArticleBookmark($user, $article, $this->clock->now()));
            } elseif (! $starred && $isStarred) {
                $this->removeBookmark($user, $article);
            }
        }

        $this->bookmarkRepository->flush();
    }

    private function removeRead(User $user, Article $article): void
    {
        $existing = $this->readRepository->findByUserAndArticle($user, $article);
        if ($existing instanceof UserArticleRead) {
            $this->readRepository->remove($existing);
        }
    }

    private function removeBookmark(User $user, Article $article): void
    {
        $existing = $this->bookmarkRepository->findByUserAndArticle($user, $article);
        if ($existing instanceof UserArticleBookmark) {
            $this->bookmarkRepository->remove($existing);
        }
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<int>
     */
    private function ids(array $articles): array
    {
        return array_map(static fn (Article $article): int => (int) $article->getId(), $articles);
    }
}
