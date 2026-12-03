<?php

declare(strict_types=1);

namespace App\Shared\AI\ValueObject;

use App\Shared\Util\Percentile;

/**
 * Completion calls of one model in a time window: how many, how many failed, and how long the answered ones took.
 * Failed calls are left out of the durations: a timeout or an instant 429 says nothing about the model's speed.
 */
final readonly class ModelCallStats
{
    public function __construct(
        public string $model,
        public int $calls,
        public int $failed,
        public ?int $medianMs,
        public ?int $p90Ms,
    ) {
    }

    /**
     * @param iterable<array{model: string, durationMs: int, succeeded: bool}> $calls
     *
     * @return list<self> most called model first
     */
    public static function fromCalls(iterable $calls): array
    {
        $byModel = [];
        foreach ($calls as $call) {
            // Keyed by model, but the name comes from the entry: PHP turns a numeric-string key into an int
            $byModel[$call['model']] ??= [
                'model' => $call['model'],
                'calls' => 0,
                'failed' => 0,
                'durations' => [],
            ];
            ++$byModel[$call['model']]['calls'];
            if ($call['succeeded']) {
                $byModel[$call['model']]['durations'][] = $call['durationMs'];
            } else {
                ++$byModel[$call['model']]['failed'];
            }
        }

        $stats = [];
        foreach ($byModel as $entry) {
            $durations = $entry['durations'];
            sort($durations);
            $stats[] = new self(
                $entry['model'],
                $entry['calls'],
                $entry['failed'],
                Percentile::nearestRank($durations, 50),
                Percentile::nearestRank($durations, 90),
            );
        }
        usort($stats, static fn (self $a, self $b): int => [$b->calls, $a->model] <=> [$a->calls, $b->model]);

        return $stats;
    }
}
