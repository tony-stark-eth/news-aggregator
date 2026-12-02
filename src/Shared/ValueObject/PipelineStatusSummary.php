<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * What the status chips of the top bar show: feed health, queued work and recent full-text failures.
 * The chip with the highest severity is the lead chip, the one shown on narrow screens.
 */
final readonly class PipelineStatusSummary
{
    public const string CHIP_SOURCES = 'sources';

    public const string CHIP_QUEUE = 'queue';

    public const string CHIP_FULL_TEXT = 'fulltext';

    public function __construct(
        public int $healthySources,
        public int $degradedSources,
        public int $failingSources,
        public int $queuedArticles,
        public int $failedFullText,
    ) {
    }

    /**
     * @param array{healthy: int, degraded: int, failing: int, disabled_health: int} $sourceHealth
     * @param array{pending_fulltext: int, pending_enrichment: int, failed_fulltext: int} $pipelineStats
     */
    public static function fromCounts(array $sourceHealth, array $pipelineStats): self
    {
        return new self(
            $sourceHealth['healthy'],
            $sourceHealth['degraded'],
            $sourceHealth['failing'],
            $pipelineStats['pending_fulltext'] + $pipelineStats['pending_enrichment'],
            $pipelineStats['failed_fulltext'],
        );
    }

    /**
     * Sources with a health state other than "disabled".
     */
    public function checkedSources(): int
    {
        return $this->healthySources + $this->degradedSources + $this->failingSources;
    }

    public function sourcesLevel(): StatusLevel
    {
        if ($this->failingSources > 0) {
            return StatusLevel::Fail;
        }

        return $this->degradedSources > 0 ? StatusLevel::Warn : StatusLevel::Ok;
    }

    public function queueLevel(): StatusLevel
    {
        return $this->queuedArticles > 0 ? StatusLevel::Busy : StatusLevel::Ok;
    }

    public function fullTextLevel(): StatusLevel
    {
        return $this->failedFullText > 0 ? StatusLevel::Warn : StatusLevel::Ok;
    }

    /**
     * The chip with the highest severity; on a tie the first of sources, queue, full text.
     */
    public function leadChip(): string
    {
        $lead = self::CHIP_SOURCES;
        $leadLevel = $this->sourcesLevel();
        foreach ([
            self::CHIP_QUEUE => $this->queueLevel(),
            self::CHIP_FULL_TEXT => $this->fullTextLevel(),
        ] as $chip => $level) {
            if ($level->severity() > $leadLevel->severity()) {
                $lead = $chip;
                $leadLevel = $level;
            }
        }

        return $lead;
    }
}
