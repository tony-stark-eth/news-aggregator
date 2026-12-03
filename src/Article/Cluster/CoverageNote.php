<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * What the AI coverage comparison says about one member: what it stresses and what it leaves out that others report.
 * Either may be null; the comparison is written in App\Enrichment, which keeps the Article context free of AI.
 */
final readonly class CoverageNote
{
    public function __construct(
        public ?string $stresses,
        public ?string $omits,
    ) {
    }
}
