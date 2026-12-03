<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * The status first part of the pipeline page: the worst light of all pipelines and one sentence about it.
 */
final readonly class PipelineOverview
{
    /**
     * @param list<PipelineState> $states
     */
    public function __construct(
        public array $states,
    ) {
    }

    public function level(): StatusLevel
    {
        $level = StatusLevel::Ok;
        foreach ($this->states as $state) {
            if ($state->level->severity() > $level->severity()) {
                $level = $state->level;
            }
        }

        return $level;
    }

    /**
     * Pipelines whose light is yellow or red.
     */
    public function attentionCount(): int
    {
        return \count(array_filter(
            $this->states,
            static fn (PipelineState $state): bool => $state->level->severity() >= StatusLevel::Warn->severity(),
        ));
    }

    public function headline(): string
    {
        $attention = $this->attentionCount();
        if ($attention > 0) {
            return $attention === 1 ? '1 pipeline needs attention.' : $attention . ' pipelines need attention.';
        }

        return $this->level() === StatusLevel::Busy ? 'All pipelines run; some work is queued.' : 'All pipelines run normally.';
    }
}
