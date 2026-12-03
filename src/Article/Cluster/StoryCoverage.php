<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * What the story page shows: the members in the order they were reported, the time span, the number of sources and
 * the spread of their tone. The members are the ones the reader may see (mute rules applied by the caller). With a
 * stored AI comparison it also has an overview, and its members a CoverageNote each.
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
        public ?string $overview = null,
    ) {
    }

    /**
     * The first report, whose headline heads the page; null when every member is hidden.
     */
    public function lead(): ?CoverageMember
    {
        return $this->members[0] ?? null;
    }

    /**
     * The same coverage with the AI comparison: the overview, and the note of each member that has one.
     *
     * @param array<int, CoverageNote> $notes by article id
     */
    public function withComparison(string $overview, array $notes): self
    {
        return new self(
            array_map(
                static fn (CoverageMember $member): CoverageMember => $member->withNote($notes[(int) $member->article->getId()] ?? null),
                $this->members,
            ),
            $this->sourceCount,
            $this->firstSeenAt,
            $this->lastSeenAt,
            $this->sentiment,
            $overview,
        );
    }
}
