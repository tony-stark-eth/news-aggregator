<?php

declare(strict_types=1);

namespace App\User\Service;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\User\Entity\User;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Entities rather than one INSERT … SELECT: the members pass the mute rules through DQL, and a story has a few dozen
 * members at most.
 */
final readonly class StoryReadMarker implements StoryReadMarkerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private UserArticleReadRepositoryInterface $readRepository,
        private ClockInterface $clock,
    ) {
    }

    public function markRead(User $user, int $clusterId): int
    {
        $members = $this->articleRepository->findStoryMembers($clusterId, $user);
        $read = $this->readRepository->findReadArticleIdsForUser(
            $user,
            array_map(static fn (Article $article): int => (int) $article->getId(), $members),
        );

        $now = $this->clock->now();
        $marked = 0;
        foreach ($members as $article) {
            if (! isset($read[(int) $article->getId()])) {
                $this->readRepository->save(new UserArticleRead($user, $article, $now));
                ++$marked;
            }
        }
        $this->readRepository->flush();

        return $marked;
    }
}
