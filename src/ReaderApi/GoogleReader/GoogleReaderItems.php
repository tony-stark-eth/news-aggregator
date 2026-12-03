<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;

/**
 * Items of a list of articles with the user's read and starred state, in the order given.
 */
final readonly class GoogleReaderItems
{
    public function __construct(
        private UserArticleReadRepositoryInterface $readRepository,
        private UserArticleBookmarkRepositoryInterface $bookmarkRepository,
        private GoogleReaderItem $item,
    ) {
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<array<string, mixed>>
     */
    public function build(User $user, array $articles): array
    {
        $ids = array_map(static fn (Article $article): int => (int) $article->getId(), $articles);
        $read = $this->readRepository->findReadArticleIdsForUser($user, $ids);
        $starred = $this->bookmarkRepository->getBookmarkedArticleIds($user, $ids);

        return array_map(fn (Article $article): array => $this->item->build(
            $article,
            isset($read[(int) $article->getId()]),
            isset($starred[(int) $article->getId()]),
        ), $articles);
    }
}
