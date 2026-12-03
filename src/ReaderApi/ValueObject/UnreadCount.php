<?php

declare(strict_types=1);

namespace App\ReaderApi\ValueObject;

/**
 * The unread articles of one source for one user: how many and when the newest of them was fetched.
 */
final readonly class UnreadCount
{
    public function __construct(
        public int $sourceId,
        public int $count,
        public \DateTimeImmutable $newest,
    ) {
    }
}
