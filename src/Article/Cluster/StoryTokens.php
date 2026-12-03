<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * The tokens of one article, each a set (token => true; PHP turns a numeric token such as "2026" into an int key):
 * the whole title, the title without its rubric ("Ukraine-Krieg: …", see StoryTokenizer), the keywords and the title
 * tokens that name something (entities; in a title that capitalises every noun, $nounsCapitalised, they are less sure).
 */
final readonly class StoryTokens
{
    /**
     * @param array<array-key, true> $title
     * @param array<array-key, true> $keywords
     * @param array<array-key, true>|null $headline the title without its rubric; null when the title has none
     * @param array<array-key, true> $entities
     */
    public function __construct(
        public array $title,
        public array $keywords,
        private ?array $headline = null,
        public array $entities = [],
        public bool $nounsCapitalised = false,
    ) {
    }

    /**
     * @return array<array-key, true>
     */
    public function headline(): array
    {
        return $this->headline ?? $this->title;
    }

    /**
     * Title and keyword tokens together.
     *
     * @return array<array-key, true>
     */
    public function all(): array
    {
        return $this->title + $this->keywords;
    }
}
