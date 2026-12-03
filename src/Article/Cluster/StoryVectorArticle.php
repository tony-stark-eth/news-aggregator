<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * The fields of a stored article that the embedding refinement reads (StoryClusterRefiner). $vector is null when the
 * article has no vector of the configured model.
 */
final readonly class StoryVectorArticle
{
    public function __construct(
        public int $id,
        public int $sourceId,
        public ?string $fingerprint,
        public \DateTimeImmutable $seenAt,
        public ?int $clusterId,
        public ?StoryVector $vector,
    ) {
    }

    /**
     * The cosine similarity of the two vectors, or null when either article has none or they differ in length.
     */
    public function similarity(self $other): ?float
    {
        if (! $this->vector instanceof StoryVector || ! $other->vector instanceof StoryVector) {
            return null;
        }

        return $this->vector->cosine($other->vector);
    }

    /**
     * Whether $other is another article with the same content fingerprint: it joined by fingerprint, not by title.
     */
    public function sharesFingerprintWith(self $other): bool
    {
        return $other->id !== $this->id && $this->fingerprint !== null && $this->fingerprint === $other->fingerprint;
    }
}
