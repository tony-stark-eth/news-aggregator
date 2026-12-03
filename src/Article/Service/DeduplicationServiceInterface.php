<?php

declare(strict_types=1);

namespace App\Article\Service;

interface DeduplicationServiceInterface
{
    /**
     * The duplicate check for one fetch of a source: an item is a duplicate when its URL is stored (any source) or
     * when the same source has an article with its fingerprint or a title at least 85 % similar among its newest
     * DeduplicationService::TITLE_LIMIT articles. Costs one query for the URLs and, on first use, one for the source.
     *
     * @param list<string> $urls the sanitized URLs of the fetched items
     */
    public function forSource(int $sourceId, array $urls): SourceDuplicates;
}
