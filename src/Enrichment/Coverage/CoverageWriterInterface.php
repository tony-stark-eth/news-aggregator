<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Entity\Article;

/**
 * Writes the AI coverage comparison of a story's members with one model call.
 */
interface CoverageWriterInterface
{
    /**
     * @param list<Article> $members in report order
     *
     * @return CoverageText|null null when the model failed or its answer did not pass the quality gate
     */
    public function write(array $members): ?CoverageText;
}
