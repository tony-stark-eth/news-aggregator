<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\Article;

/**
 * The fields of a stored article that clustering reads: the title as the feed delivered it (translation replaces the
 * title later) and, as $seenAt, the publication time or, without one, the fetch time.
 */
final readonly class StoryArticle
{
    /**
     * @param list<string> $keywords
     */
    public function __construct(
        public int $id,
        public int $sourceId,
        public string $title,
        public array $keywords,
        public ?string $fingerprint,
        public \DateTimeImmutable $seenAt,
        public ?int $clusterId = null,
    ) {
    }

    /**
     * @throws \LogicException when the article is not stored yet
     */
    public static function fromArticle(Article $article): self
    {
        $id = $article->getId() ?? throw new \LogicException('Only a stored article can join a story.');

        return new self(
            $id,
            (int) $article->getSource()->getId(),
            $article->getTitleOriginal() ?? $article->getTitle(),
            $article->getKeywords() ?? [],
            $article->getFingerprint(),
            $article->getPublishedAt() ?? $article->getFetchedAt(),
            $article->getCluster()?->getId(),
        );
    }
}
