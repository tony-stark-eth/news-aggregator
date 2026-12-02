<?php

declare(strict_types=1);

namespace App\Source\Entity;

use App\Shared\Entity\Category;
use App\Source\ValueObject\FeedUrl;
use App\Source\ValueObject\SourceHealth;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'source')]
class Source
{
    /**
     * Full-text fetches in a row that failed. Full text switches off at FULL_TEXT_FAILURE_LIMIT.
     */
    public const int FULL_TEXT_FAILURE_LIMIT = 10;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 2048, unique: true)]
    private string $feedUrl;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $siteUrl = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Category $category;

    #[ORM\Column]
    private bool $enabled = true;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $errorCount = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastErrorMessage = null;

    #[ORM\Column(length: 20, enumType: SourceHealth::class)]
    private SourceHealth $healthStatus = SourceHealth::Healthy;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastFetchedAt = null;

    #[ORM\Column(length: 5, nullable: true)]
    private ?string $language = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $fetchIntervalMinutes = null;

    #[ORM\Column]
    private bool $fullTextEnabled = true;

    #[ORM\Column(type: Types::SMALLINT, options: [
        'default' => 0,
    ])]
    private int $fullTextFailureStreak = 0;

    /**
     * When full text was switched off because every fetch failed, e.g. behind bot protection or a paywall.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $fullTextDisabledAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastErrorAt = null;

    /**
     * When a fetch was last put on the queue. A fetch that is queued but not done yet, or one
     * that ended without recording success or failure, does not make the source due again.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $fetchRequestedAt = null;

    #[ORM\Column]
    private int $successCount = 0;

    #[ORM\Column]
    private int $failureCount = 0;

    #[ORM\Column(nullable: true)]
    private ?float $reliabilityWeight = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $name,
        string $feedUrl,
        Category $category,
        \DateTimeImmutable $createdAt,
    ) {
        new FeedUrl($feedUrl); // validate feed URL format
        $this->name = $name;
        $this->feedUrl = $feedUrl;
        $this->category = $category;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getFeedUrl(): string
    {
        return $this->feedUrl;
    }

    public function setFeedUrl(string $feedUrl): void
    {
        new FeedUrl($feedUrl);
        $this->feedUrl = $feedUrl;
    }

    public function getSiteUrl(): ?string
    {
        return $this->siteUrl;
    }

    public function setSiteUrl(?string $siteUrl): void
    {
        $this->siteUrl = $siteUrl;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): void
    {
        $this->category = $category;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getErrorCount(): int
    {
        return $this->errorCount;
    }

    public function getLastErrorMessage(): ?string
    {
        return $this->lastErrorMessage;
    }

    public function getHealthStatus(): SourceHealth
    {
        return $this->healthStatus;
    }

    public function getLastFetchedAt(): ?\DateTimeImmutable
    {
        return $this->lastFetchedAt;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): void
    {
        $this->language = $language;
    }

    public function getFetchIntervalMinutes(): ?int
    {
        return $this->fetchIntervalMinutes;
    }

    public function setFetchIntervalMinutes(?int $fetchIntervalMinutes): void
    {
        $this->fetchIntervalMinutes = $fetchIntervalMinutes;
    }

    public function isFullTextEnabled(): bool
    {
        return $this->fullTextEnabled;
    }

    /**
     * Switching full text on gives the source a new chance: the failure streak starts over.
     */
    public function setFullTextEnabled(bool $fullTextEnabled): void
    {
        if ($fullTextEnabled && ! $this->fullTextEnabled) {
            $this->fullTextFailureStreak = 0;
            $this->fullTextDisabledAt = null;
        }

        $this->fullTextEnabled = $fullTextEnabled;
    }

    public function getFullTextFailureStreak(): int
    {
        return $this->fullTextFailureStreak;
    }

    public function getFullTextDisabledAt(): ?\DateTimeImmutable
    {
        return $this->fullTextDisabledAt;
    }

    public function recordFullTextSuccess(): void
    {
        $this->fullTextFailureStreak = 0;
    }

    /**
     * @return bool whether this failure switched full text off
     */
    public function recordFullTextFailure(\DateTimeImmutable $now): bool
    {
        if (! $this->fullTextEnabled) {
            return false;
        }

        $this->fullTextFailureStreak = min($this->fullTextFailureStreak + 1, self::FULL_TEXT_FAILURE_LIMIT);
        if ($this->fullTextFailureStreak < self::FULL_TEXT_FAILURE_LIMIT) {
            return false;
        }

        $this->fullTextEnabled = false;
        $this->fullTextDisabledAt = $now;

        return true;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastErrorAt(): ?\DateTimeImmutable
    {
        return $this->lastErrorAt;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }

    public function getReliabilityWeight(): ?float
    {
        return $this->reliabilityWeight;
    }

    public function setReliabilityWeight(?float $reliabilityWeight): void
    {
        $this->reliabilityWeight = $reliabilityWeight;
    }

    public function getSuccessRate(): ?float
    {
        $total = $this->successCount + $this->failureCount;

        if ($total === 0) {
            return null;
        }

        return round($this->successCount / $total * 100, 1);
    }

    public function getFetchRequestedAt(): ?\DateTimeImmutable
    {
        return $this->fetchRequestedAt;
    }

    public function markFetchRequested(\DateTimeImmutable $requestedAt): void
    {
        $this->fetchRequestedAt = $requestedAt;
    }

    /**
     * The interval of the source, else the one of its category, else the default setting.
     */
    public function getEffectiveFetchIntervalMinutes(int $defaultIntervalMinutes): int
    {
        return $this->fetchIntervalMinutes
            ?? $this->category->getFetchIntervalMinutes()
            ?? $defaultIntervalMinutes;
    }

    /**
     * An enabled source is due when it was never fetched, or when its interval has passed since
     * the last fetch, the last failure or the last queued fetch, whichever is latest.
     */
    public function isFetchDue(\DateTimeImmutable $now, int $defaultIntervalMinutes): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $attempts = array_filter(
            [$this->lastFetchedAt, $this->lastErrorAt, $this->fetchRequestedAt],
            static fn (?\DateTimeImmutable $at): bool => $at instanceof \DateTimeImmutable,
        );
        if ($attempts === []) {
            return true;
        }

        $interval = $this->getEffectiveFetchIntervalMinutes($defaultIntervalMinutes);

        return max($attempts)->modify(sprintf('+%d minutes', $interval)) <= $now;
    }

    public function recordSuccess(\DateTimeImmutable $fetchedAt): void
    {
        $this->errorCount = 0;
        $this->lastErrorMessage = null;
        $this->healthStatus = SourceHealth::Healthy;
        $this->lastFetchedAt = $fetchedAt;
        $this->successCount++;
    }

    public function recordFailure(string $errorMessage, \DateTimeImmutable $failedAt): void
    {
        $this->errorCount++;
        $this->lastErrorMessage = $errorMessage;
        $this->lastErrorAt = $failedAt;
        $this->failureCount++;

        $this->healthStatus = match (true) {
            $this->errorCount >= 5 => SourceHealth::Disabled,
            $this->errorCount >= 3 => SourceHealth::Failing,
            $this->errorCount >= 1 => SourceHealth::Degraded,
            default => SourceHealth::Healthy,
        };

        if ($this->healthStatus === SourceHealth::Disabled) {
            $this->enabled = false;
        }
    }
}
