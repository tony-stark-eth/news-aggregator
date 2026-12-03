<?php

declare(strict_types=1);

namespace App\Article\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A story: articles of several sources about the same event (docs/todo/package-15-story-clusters.md). A cluster
 * exists only from its second member on; single articles keep article.cluster_id NULL. The counts are
 * denormalised for the badge and the ranking. The coverage columns belong to the AI comparison (step 5). $liftedAt
 * moves the story's card up in the newest-first list when a new source joins within a day of the first report
 * (App\Article\Cluster\StoryLift).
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

    /**
     * How many AI coverage comparisons were stored (App\Article\Cluster\CoverageCriteria::MAX_RUNS at most).
     */
    #[ORM\Column(type: Types::SMALLINT, options: [
        'default' => 0,
    ])]
    private int $coverageRuns = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $liftedAt = null;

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

    /**
     * Sets the time span anew after a member left, from the report times of the members that stay.
     */
    public function respan(\DateTimeImmutable $firstSeenAt, \DateTimeImmutable $lastSeenAt): void
    {
        $this->firstSeenAt = min($firstSeenAt, $lastSeenAt);
        $this->lastSeenAt = max($firstSeenAt, $lastSeenAt);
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

    public function getLiftedAt(): ?\DateTimeImmutable
    {
        return $this->liftedAt;
    }

    /**
     * Sets the time the newest-first list sorts the story's card by, when that is later than the card's own time.
     */
    public function liftTo(?\DateTimeImmutable $liftedAt): void
    {
        $this->liftedAt = $liftedAt;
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

    public function getCoverageRuns(): int
    {
        return $this->coverageRuns;
    }

    /**
     * Stores an AI coverage comparison (it passed the quality gate) written when the story had $sourceCount sources.
     *
     * @param array<string, mixed> $coverageText
     */
    public function storeCoverage(array $coverageText, int $sourceCount): void
    {
        $this->coverageText = $coverageText;
        $this->coverageSourceCount = $sourceCount;
        ++$this->coverageRuns;
    }
}
