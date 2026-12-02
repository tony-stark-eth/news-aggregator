<?php

declare(strict_types=1);

namespace App\Source\Dto;

/**
 * Dry run of an OPML import: every feed with its category and whether it would be added.
 */
final readonly class OpmlImportPreviewDto
{
    /**
     * @param list<OpmlFeedPreviewDto> $feeds
     * @param list<string>             $newCategories categories the import would create
     */
    public function __construct(
        public array $feeds,
        public array $newCategories,
    ) {
    }

    public function newCount(): int
    {
        return $this->countByStatus(OpmlFeedPreviewDto::STATUS_NEW);
    }

    public function existingCount(): int
    {
        return $this->countByStatus(OpmlFeedPreviewDto::STATUS_EXISTING);
    }

    public function repeatedCount(): int
    {
        return $this->countByStatus(OpmlFeedPreviewDto::STATUS_REPEATED);
    }

    private function countByStatus(string $status): int
    {
        return \count(array_filter(
            $this->feeds,
            static fn (OpmlFeedPreviewDto $feed): bool => $feed->status === $status,
        ));
    }
}
