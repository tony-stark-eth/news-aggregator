<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

/**
 * The daily cap of AI coverage comparisons (COVERAGE_DAILY_LIMIT): every queued job counts, also one that fails and
 * is queued again later.
 */
interface CoverageBudgetInterface
{
    /**
     * How many comparisons may still be queued today.
     */
    public function remaining(): int;

    public function spend(int $count): void;
}
