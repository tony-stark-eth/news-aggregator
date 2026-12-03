<?php

declare(strict_types=1);

namespace App\Article\Service;

/**
 * What one fetch of a source compares its items with: the stored URLs among the feed's items (any source) and, loaded
 * on first use, title and fingerprint of the source's newest articles. Items of another source with the same text are
 * no duplicates; they are stored and join the story (docs/todo/package-15-story-clusters.md). Mutable on purpose:
 * stored items are remembered, so a feed that lists an item twice stores it once.
 */
final class SourceDuplicates
{
    public const float TITLE_SIMILARITY_THRESHOLD = 0.85;

    /**
     * @var array<string, true>
     */
    private array $urls = [];

    /**
     * @var array<string, true>
     */
    private array $fingerprints = [];

    /**
     * @var list<string> lower case, trimmed
     */
    private array $titles = [];

    /**
     * @param list<string>                                                                $storedUrls
     * @param (\Closure(): iterable<array{title: string, fingerprint: string|null}>)|null $loader
     */
    public function __construct(
        array $storedUrls,
        private ?\Closure $loader = null,
    ) {
        foreach ($storedUrls as $url) {
            $this->urls[$url] = true;
        }
    }

    public function isDuplicate(string $url, string $title, ?string $fingerprint): bool
    {
        if (isset($this->urls[$url])) {
            return true;
        }

        $this->load();
        if ($fingerprint !== null && isset($this->fingerprints[$fingerprint])) {
            return true;
        }

        return $this->hasSimilarTitle($this->normalize($title));
    }

    public function remember(string $url, string $title, ?string $fingerprint): void
    {
        $this->urls[$url] = true;
        $this->add($title, $fingerprint);
    }

    /**
     * An empty title matches nothing: the stored titles are never empty and similar_text() gives 0 % then.
     */
    private function hasSimilarTitle(string $title): bool
    {
        foreach ($this->titles as $stored) {
            similar_text($title, $stored, $percent);
            if ($percent / 100 >= self::TITLE_SIMILARITY_THRESHOLD) {
                return true;
            }
        }

        return false;
    }

    private function add(string $title, ?string $fingerprint): void
    {
        if ($fingerprint !== null) {
            $this->fingerprints[$fingerprint] = true;
        }

        $normalized = $this->normalize($title);
        if ($normalized !== '') {
            $this->titles[] = $normalized;
        }
    }

    private function normalize(string $title): string
    {
        return mb_strtolower(trim($title));
    }

    private function load(): void
    {
        if (! $this->loader instanceof \Closure) {
            return;
        }

        $loader = $this->loader;
        $this->loader = null;
        foreach ($loader() as $row) {
            $this->add($row['title'], $row['fingerprint']);
        }
    }
}
