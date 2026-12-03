<?php

declare(strict_types=1);

namespace App\Article\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A story: articles of several sources about the same event (docs/todo/package-15-story-clusters.md). A cluster
 * exists only from its second member on; single articles keep article.cluster_id NULL. The counts are
 * denormalised for the badge and the ranking. The coverage columns belong to the AI comparison (step 5).
 */
#[ORM\Entity]
#[ORM\Table(name: 'story_cluster')]
#[ORM\Index(name: 'idx_story_cluster_last_seen_at', columns: ['last_seen_at'])]
class StoryCluster
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $firstSeenAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $lastSeenAt;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $articleCount = 0;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $sourceCount = 0;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $coverageText = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $coverageSourceCount = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $coverageRequestedAt = null;

    public function __construct(\DateTimeImmutable $firstSeenAt, \DateTimeImmutable $lastSeenAt)
    {
        $this->firstSeenAt = min($firstSeenAt, $lastSeenAt);
        $this->lastSeenAt = max($firstSeenAt, $lastSeenAt);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }

    public function getLastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    /**
     * Widens the time span to a member seen at $seenAt.
     */
    public function recordSeen(\DateTimeImmutable $seenAt): void
    {
        $this->firstSeenAt = min($this->firstSeenAt, $seenAt);
        $this->lastSeenAt = max($this->lastSeenAt, $seenAt);
    }

    public function getArticleCount(): int
    {
        return $this->articleCount;
    }

    public function getSourceCount(): int
    {
        return $this->sourceCount;
    }

    public function updateCounts(int $articleCount, int $sourceCount): void
    {
        $this->articleCount = $articleCount;
        $this->sourceCount = $sourceCount;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getCoverageText(): ?array
    {
        return $this->coverageText;
    }

    public function getCoverageSourceCount(): ?int
    {
        return $this->coverageSourceCount;
    }

    public function getCoverageRequestedAt(): ?\DateTimeImmutable
    {
        return $this->coverageRequestedAt;
    }
}
