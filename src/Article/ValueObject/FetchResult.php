<?php

declare(strict_types=1);

namespace App\Article\ValueObject;

use App\Article\Event\ArticleCreated;
use App\Source\Entity\Source;

final readonly class FetchResult
{
    /**
     * @param list<ArticleCreated> $created one event per stored article, dispatched after the flush
     */
    public function __construct(
        public int $persistedCount,
        public array $created,
        public ?Source $source,
    ) {
    }
}
