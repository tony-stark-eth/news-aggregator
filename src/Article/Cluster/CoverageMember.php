<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\Article;

/**
 * One article in a story's timeline: when it came relative to the first report, its headline in the display language
 * (and the original when it was translated), whether it repeats an earlier member's text (wire copy) and the keywords
 * no other member has.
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
    ) {
    }
}
