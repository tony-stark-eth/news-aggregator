<?php

declare(strict_types=1);

namespace App\Enrichment\Service;

use App\Shared\Text\StopWords;

final readonly class RuleBasedKeywordExtractionService implements KeywordExtractionServiceInterface
{
    private const int MAX_KEYWORDS = 8;

    public function __construct(
        private KeywordFilterService $keywordFilter,
    ) {
    }

    public function extract(string $title, ?string $contentText): array
    {
        $text = $title . ' ' . ($contentText ?? '');
        $properNouns = $this->extractProperNouns($text);
        $unique = array_values(array_unique($properNouns));

        $capped = \array_slice($unique, 0, self::MAX_KEYWORDS);

        return $this->keywordFilter->filter($capped);
    }

    /**
     * @return list<string>
     */
    private function extractProperNouns(string $text): array
    {
        // Match sequences of capitalized words (2+ chars each)
        $matches = [];
        preg_match_all(
            '/\b([A-Z][a-z]+(?:\s+[A-Z][a-z]+)+)\b/',
            $text,
            $matches,
        );

        $multiWord = $matches[1];

        // Also match single capitalized words (proper nouns)
        $singleMatches = [];
        preg_match_all(
            '/\b([A-Z][a-z]{2,})\b/',
            $text,
            $singleMatches,
        );

        $singleWords = $singleMatches[1];

        return $this->filterStopWords([...$multiWord, ...$singleWords]);
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function filterStopWords(array $words): array
    {
        return array_values(array_filter(
            $words,
            // Also drops multi-word phrases whose first word is a stop word ("The White House")
            static fn (string $word): bool => ! StopWords::contains(explode(' ', $word)[0]),
        ));
    }
}
