<?php

declare(strict_types=1);

namespace App\Enrichment\Service;

use App\Shared\Text\StopWords;

final readonly class KeywordFilterService
{
    private const int MIN_LENGTH = 3;

    private const int MAX_KEYWORDS = 5;

    /**
     * Filter keywords by removing short tokens, stop words, and limiting count.
     *
     * @param list<string> $keywords
     *
     * @return list<string>
     */
    public function filter(array $keywords): array
    {
        $filtered = [];
        foreach ($keywords as $keyword) {
            $trimmed = trim($keyword);

            if (mb_strlen($trimmed) < self::MIN_LENGTH) {
                continue;
            }

            if (StopWords::contains($trimmed)) {
                continue;
            }

            $filtered[] = $trimmed;
        }

        return array_slice($filtered, 0, self::MAX_KEYWORDS);
    }
}
