<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * Lowest, mean and highest tone (-1 to +1) of a story's members that have one.
 */
final readonly class SentimentSpread
{
    private function __construct(
        public float $min,
        public float $mean,
        public float $max,
    ) {
    }

    /**
     * @param array<float> $scores
     */
    public static function fromScores(array $scores): ?self
    {
        if ($scores === []) {
            return null;
        }

        return new self(min($scores), array_sum($scores) / \count($scores), max($scores));
    }
}
