<?php

declare(strict_types=1);

namespace App\Article\ValueObject;

use App\Shared\ValueObject\EnrichmentMethod;

/**
 * Articles whose enrichment completed in a time window, and how long AI-enriched ones waited after the fetch.
 * Rule-based articles complete while they are fetched, so their waiting time says nothing about the pipeline.
 */
final readonly class EnrichmentThroughput
{
    /**
     * @param positive-int $hours
     */
    public function __construct(
        public int $hours,
        public int $total,
        public int $ai,
        public ?int $medianWaitSeconds,
        public ?int $p90WaitSeconds,
    ) {
    }

    /**
     * @param positive-int $hours
     * @param iterable<array{fetchedAt: \DateTimeImmutable, enrichedAt: \DateTimeImmutable, enrichmentMethod: ?EnrichmentMethod}> $timings
     */
    public static function fromTimings(int $hours, iterable $timings): self
    {
        $total = 0;
        $waits = [];
        foreach ($timings as $timing) {
            ++$total;
            if ($timing['enrichmentMethod'] === EnrichmentMethod::Ai) {
                $waits[] = max(0, $timing['enrichedAt']->getTimestamp() - $timing['fetchedAt']->getTimestamp());
            }
        }
        sort($waits);

        return new self($hours, $total, \count($waits), self::percentile($waits, 50), self::percentile($waits, 90));
    }

    public function perHour(): float
    {
        return round($this->total / $this->hours, 1);
    }

    /**
     * Nearest-rank percentile of sorted values.
     *
     * @param list<int> $sorted
     */
    private static function percentile(array $sorted, int $percent): ?int
    {
        if ($sorted === []) {
            return null;
        }

        $rank = (int) ceil($percent / 100 * \count($sorted));

        return $sorted[max(1, $rank) - 1];
    }
}
