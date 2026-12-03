<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

/**
 * The quality gate's answer: the comparison to store, or why the model's answer was rejected.
 */
final readonly class CoverageVerdict
{
    private function __construct(
        public ?CoverageText $text,
        public ?string $rejection,
    ) {
    }

    public static function accepted(CoverageText $text): self
    {
        return new self($text, null);
    }

    public static function rejected(string $reason): self
    {
        return new self(null, $reason);
    }
}
