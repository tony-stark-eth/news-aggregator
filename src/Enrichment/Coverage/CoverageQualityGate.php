<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Cluster\CoverageNote;

/**
 * Checks the model's answer to the coverage prompt before anything is stored: a JSON object (a Markdown code fence
 * around it is tolerated), a non-empty overview of at most 600 characters, a list of sources whose article ids are
 * members that were sent, each once, notes of at most 300 characters, and notes for at least two sources.
 */
final readonly class CoverageQualityGate
{
    public const int MAX_OVERVIEW_LENGTH = 600;

    public const int MAX_NOTE_LENGTH = 300;

    public const int MIN_SOURCES = 2;

    /**
     * @param list<int> $memberIds the articles the prompt named
     */
    public static function check(string $answer, array $memberIds): CoverageVerdict
    {
        $decoded = self::decode($answer);
        if ($decoded === null) {
            return CoverageVerdict::rejected('not a JSON object');
        }

        $overview = $decoded['overview'] ?? null;
        $overview = \is_string($overview) ? trim($overview) : '';
        if ($overview === '') {
            return CoverageVerdict::rejected('no overview');
        }
        if (mb_strlen($overview) > self::MAX_OVERVIEW_LENGTH) {
            return CoverageVerdict::rejected('overview too long');
        }

        $sources = $decoded['sources'] ?? null;
        if (! \is_array($sources)) {
            return CoverageVerdict::rejected('no sources');
        }

        return self::notes($overview, $sources, $memberIds);
    }

    /**
     * @param array<mixed> $sources
     * @param list<int> $memberIds
     */
    private static function notes(string $overview, array $sources, array $memberIds): CoverageVerdict
    {
        $notes = [];
        foreach ($sources as $source) {
            $entry = self::entry($source, $memberIds, $notes);
            if (\is_string($entry)) {
                return CoverageVerdict::rejected($entry);
            }
            $notes[$entry[0]] = $entry[1];
        }

        $notes = array_filter($notes, static fn (CoverageNote $note): bool => $note->stresses !== null || $note->omits !== null);
        if (\count($notes) < self::MIN_SOURCES) {
            return CoverageVerdict::rejected('too few sources');
        }

        return CoverageVerdict::accepted(new CoverageText($overview, $notes));
    }

    /**
     * @param list<int> $memberIds
     * @param array<int, CoverageNote> $notes the entries accepted so far
     *
     * @return array{int, CoverageNote}|string the article id and its note, or why the entry is rejected
     */
    private static function entry(mixed $source, array $memberIds, array $notes): array|string
    {
        $articleId = \is_array($source) ? self::articleId($source['article_id'] ?? null) : null;
        if ($articleId === null || ! \in_array($articleId, $memberIds, true)) {
            return 'unknown article';
        }
        if (isset($notes[$articleId])) {
            return 'duplicate article';
        }

        /** @var array<mixed> $source */
        $note = self::note($source);

        return $note instanceof CoverageNote ? [$articleId, $note] : 'note too long';
    }

    /**
     * Models write ids as numbers, now and then as strings: "17945", "[17945]" or "#17945".
     */
    private static function articleId(mixed $value): ?int
    {
        if (\is_string($value) && preg_match('/^\s*\[?#?(\d+)]?\s*$/', $value, $match) === 1) {
            return (int) $match[1];
        }

        return \is_int($value) ? $value : null;
    }

    /**
     * The trimmed notes, empty ones as null; null when one is too long.
     *
     * @param array<mixed> $source
     */
    private static function note(array $source): ?CoverageNote
    {
        $stresses = self::text($source['stresses'] ?? null);
        $omits = self::text($source['omits'] ?? null);
        if (mb_strlen((string) $stresses) > self::MAX_NOTE_LENGTH || mb_strlen((string) $omits) > self::MAX_NOTE_LENGTH) {
            return null;
        }

        return new CoverageNote($stresses, $omits);
    }

    private static function text(mixed $value): ?string
    {
        $text = \is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }

    /**
     * @return array<mixed>|null
     */
    private static function decode(string $answer): ?array
    {
        $json = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($answer)) ?? $answer;

        try {
            $decoded = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($decoded) ? $decoded : null;
    }
}
