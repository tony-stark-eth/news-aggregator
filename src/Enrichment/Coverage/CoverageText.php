<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Cluster\CoverageNote;

/**
 * An AI coverage comparison as stored in story_cluster.coverage_text:
 * {"overview": "...", "sources": [{"article_id": 1, "stresses": "...", "omits": null}], "model": "..."}.
 */
final readonly class CoverageText
{
    /**
     * @param array<int, CoverageNote> $notes by article id
     */
    public function __construct(
        public string $overview,
        public array $notes,
        public ?string $model = null,
    ) {
    }

    public function writtenBy(string $model): self
    {
        return new self($this->overview, $this->notes, $model);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $sources = [];
        foreach ($this->notes as $articleId => $note) {
            $sources[] = [
                'article_id' => $articleId,
                'stresses' => $note->stresses,
                'omits' => $note->omits,
            ];
        }

        return [
            'overview' => $this->overview,
            'sources' => $sources,
            'model' => $this->model,
        ];
    }

    /**
     * The stored comparison, or null when there is none or it does not have the expected shape.
     *
     * @param array<string, mixed>|null $stored
     */
    public static function fromStored(?array $stored): ?self
    {
        $overview = $stored['overview'] ?? null;
        $sources = $stored['sources'] ?? null;
        if (! \is_string($overview) || trim($overview) === '' || ! \is_array($sources)) {
            return null;
        }

        $notes = [];
        foreach ($sources as $source) {
            $note = self::storedNote($source);
            if ($note === null) {
                return null;
            }
            $notes[$note[0]] = $note[1];
        }

        $model = $stored['model'] ?? null;

        return new self($overview, $notes, \is_string($model) ? $model : null);
    }

    /**
     * @return array{int, CoverageNote}|null
     */
    private static function storedNote(mixed $source): ?array
    {
        if (! \is_array($source) || ! \is_int($source['article_id'] ?? null)) {
            return null;
        }

        $stresses = $source['stresses'] ?? null;
        $omits = $source['omits'] ?? null;
        if (! self::isText($stresses) || ! self::isText($omits)) {
            return null;
        }

        return [$source['article_id'], new CoverageNote($stresses, $omits)];
    }

    /**
     * @phpstan-assert-if-true string|null $value
     */
    private static function isText(mixed $value): bool
    {
        return $value === null || \is_string($value);
    }
}
