<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\Article;

/**
 * One article in a story's timeline: when it came relative to the first report, its headline in the display language
 * (and the original when it was translated), whether it repeats an earlier member's text (wire copy), the keywords
 * no other member has and, with an AI comparison, what it stresses and leaves out.
 */
final readonly class CoverageMember
{
    /**
     * @param list<string> $stresses
     */
    public function __construct(
        public Article $article,
        public \DateTimeImmutable $seenAt,
        public string $offset,
        public string $headline,
        public ?string $originalHeadline,
        public ?string $sameTextAs,
        public array $stresses,
        public ?CoverageNote $note = null,
    ) {
    }

    public function withNote(?CoverageNote $note): self
    {
        return new self(
            $this->article,
            $this->seenAt,
            $this->offset,
            $this->headline,
            $this->originalHeadline,
            $this->sameTextAs,
            $this->stresses,
            $note,
        );
    }
}
