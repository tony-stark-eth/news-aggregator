<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * What the story page shows: the members in the order they were reported, the time span, the number of sources and
 * the spread of their tone. The members are the ones the reader may see (mute rules applied by the caller).
 */
final readonly class StoryCoverage
{
    /**
     * @param list<CoverageMember> $members first report first
     */
    public function __construct(
        public array $members,
        public int $sourceCount,
        public \DateTimeImmutable $firstSeenAt,
        public \DateTimeImmutable $lastSeenAt,
        public ?SentimentSpread $sentiment,
    ) {
    }

    /**
     * The first report, whose headline heads the page; null when every member is hidden.
     */
    public function lead(): ?CoverageMember
    {
        return $this->members[0] ?? null;
    }
}
