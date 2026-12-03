<?php

declare(strict_types=1);

namespace App\ReaderApi\ValueObject;

/**
 * Which articles a bulk "mark read" covers: those fetched at or before $before, of one source, one category or all.
 * The fetch time, not the publication time, because clients send the time of their last refresh: an old article
 * fetched after it was not on the client's screen yet.
 */
final readonly class ReadBefore
{
    private function __construct(
        public \DateTimeImmutable $before,
        public ?int $sourceId = null,
        public ?int $categoryId = null,
    ) {
    }

    public static function all(\DateTimeImmutable $before): self
    {
        return new self($before);
    }

    public static function source(int $sourceId, \DateTimeImmutable $before): self
    {
        return new self($before, sourceId: $sourceId);
    }

    public static function category(int $categoryId, \DateTimeImmutable $before): self
    {
        return new self($before, categoryId: $categoryId);
    }
}
