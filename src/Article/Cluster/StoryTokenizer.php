<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Shared\Text\StopWords;

/**
 * Turns a title and its keywords into story tokens: lower case, split on everything but letters and digits, drop
 * stop words and words shorter than three characters (numbers with two or more digits stay), cut each word to
 * STEM_LENGTH characters as a cheap stem. No accent folding: the standalone app's trimmed ICU data may lack the
 * normaliser. A short lead before the first colon ("Ukraine-Krieg: …", "+++ DFB-Pokal +++: …") is a rubric: its
 * words name the topic, not the event, so StorySimilarity does not count them as shared title words.
 *
 * Entity tokens come from the title as written: acronyms, camel case, numbers of two or more digits and capitalised
 * words. A German title (umlauts or a common German word) capitalises every noun, so there a capitalised word at
 * the start of the title, after a colon or a full stop, or in quotes does not count; in other titles it does.
 */
final readonly class StoryTokenizer
{
    public const int STEM_LENGTH = 6;

    private const int MIN_LENGTH = 3;

    private const int MAX_RUBRIC_WORDS = 3;

    private const string GERMAN = '/[äöüß]|\b(der|die|das|und|mit|von|im|auf|nach|bei|zum|zur|ist|wird|nicht|ein|eine|des|dem|den|vor|gegen|aus)\b/u';

    private const string NAME = '/^\p{N}{2,}$|^\p{Lu}{2,}$|\p{Ll}\p{Lu}|^\p{Lu}\p{Ll}*\p{Lu}/u';

    /**
     * @param list<string> $keywords
     */
    public function tokenize(string $title, array $keywords): StoryTokens
    {
        $nounsCapitalised = preg_match(self::GERMAN, mb_strtolower($title)) === 1;

        return new StoryTokens(
            $this->tokens($title),
            $this->tokens(implode(' ', $keywords)),
            $this->headline($title),
            $this->entities($title, $nounsCapitalised),
            $nounsCapitalised,
        );
    }

    /**
     * @return array<array-key, true>
     */
    public function tokens(string $text): array
    {
        $tokens = [];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), flags: \PREG_SPLIT_NO_EMPTY);
        foreach ($words === false ? [] : $words as $word) {
            if ($this->keeps($word)) {
                $tokens[mb_substr($word, 0, self::STEM_LENGTH)] = true;
            }
        }

        return $tokens;
    }

    /**
     * @return array<array-key, true>|null the tokens after the rubric, or null without one
     */
    private function headline(string $title): ?array
    {
        $colon = mb_strpos($title, ':');
        if ($colon === false || \count($this->tokens(mb_substr($title, 0, $colon))) > self::MAX_RUBRIC_WORDS) {
            return null;
        }

        return $this->tokens(mb_substr($title, $colon + 1));
    }

    /**
     * @return array<array-key, true>
     */
    private function entities(string $title, bool $nounsCapitalised): array
    {
        $entities = [];
        $sentenceStart = true;
        $words = preg_split('/\s+/u', $title, flags: \PREG_SPLIT_NO_EMPTY);
        foreach ($words === false ? [] : $words as $word) {
            $quoted = preg_match('/^[„"“\'‘«»]/u', $word) === 1;
            $entities += $this->namedIn($word, $nounsCapitalised && ($sentenceStart || $quoted));
            $sentenceStart = preg_match('/[:.!?]["“”»]?$/u', $word) === 1;
        }

        return $entities;
    }

    /**
     * @return array<array-key, true> the tokens of the parts of $word that name something
     */
    private function namedIn(string $word, bool $capitalIsNoHint): array
    {
        $named = [];
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $word, flags: \PREG_SPLIT_NO_EMPTY);
        foreach ($parts === false ? [] : $parts as $part) {
            if (preg_match(self::NAME, $part) === 1 || (! $capitalIsNoHint && preg_match('/^\p{Lu}/u', $part) === 1)) {
                $named += $this->tokens($part);
            }
        }

        return $named;
    }

    private function keeps(string $word): bool
    {
        if (preg_match('/^\p{N}+$/u', $word) === 1) {
            return mb_strlen($word) >= 2;
        }

        return mb_strlen($word) >= self::MIN_LENGTH && ! StopWords::contains($word);
    }
}
