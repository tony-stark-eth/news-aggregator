<?php

declare(strict_types=1);

namespace App\Digest\ValueObject;

/**
 * A digest's cron expression, read for people: a sentence for the common patterns and the next runs.
 */
final readonly class DigestSchedule
{
    /**
     * @param list<\DateTimeImmutable> $nextRuns
     */
    public function __construct(
        public string $expression,
        public bool $valid,
        public ?string $description,
        public array $nextRuns,
    ) {
    }
}
