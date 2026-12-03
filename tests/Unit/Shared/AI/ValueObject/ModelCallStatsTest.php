<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\ValueObject;

use App\Shared\AI\ValueObject\ModelCallStats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModelCallStats::class)]
final class ModelCallStatsTest extends TestCase
{
    public function testNoCallsGiveNoStats(): void
    {
        self::assertSame([], ModelCallStats::fromCalls([]));
    }

    public function testCallsAreGroupedPerModelAndFailuresStayOutOfTheDurations(): void
    {
        $stats = ModelCallStats::fromCalls([
            $this->call('b/model', 900),
            $this->call('a/model', 3000),
            $this->call('a/model', 1000),
            $this->call('a/model', 60000, false),
            $this->call('a/model', 2000),
            $this->call('c/model', 100, false),
        ]);

        self::assertEquals([
            new ModelCallStats('a/model', 4, 1, 2000, 3000),
            new ModelCallStats('b/model', 1, 0, 900, 900),
            new ModelCallStats('c/model', 1, 1, null, null),
        ], $stats);
    }

    public function testModelsWithEqualCallsAreSortedByName(): void
    {
        $stats = ModelCallStats::fromCalls([$this->call('z/model', 1), $this->call('m/model', 1)]);

        self::assertSame(['m/model', 'z/model'], array_map(static fn (ModelCallStats $stat): string => $stat->model, $stats));
    }

    public function testANumericModelNameStaysAString(): void
    {
        self::assertSame('42', ModelCallStats::fromCalls([$this->call('42', 5)])[0]->model);
    }

    /**
     * @return array{model: string, durationMs: int, succeeded: bool}
     */
    private function call(string $model, int $durationMs, bool $succeeded = true): array
    {
        return [
            'model' => $model,
            'durationMs' => $durationMs,
            'succeeded' => $succeeded,
        ];
    }
}
