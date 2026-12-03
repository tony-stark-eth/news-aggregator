<?php

declare(strict_types=1);

namespace App\ReaderApi\ValueObject;

/**
 * An article id with its fetch time: one row of Google Reader's `stream/items/ids`.
 */
final readonly class ItemRef
{
    public function __construct(
        public int $id,
        public \DateTimeImmutable $fetchedAt,
    ) {
    }
}
