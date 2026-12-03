<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

/**
 * A Google Reader item id: the article id, written as `tag:google.com,2005:reader/item/<16 hex>` in item contents and
 * as a decimal number in item refs. Clients send either form or the bare 16 hex digits; a string of exactly 16 hex
 * digits is always read as hex (article ids never reach 16 decimal digits).
 */
final readonly class ItemId
{
    public const string LONG_PREFIX = 'tag:google.com,2005:reader/item/';

    private function __construct(
        public int $id,
    ) {
    }

    public static function of(int $id): self
    {
        return new self($id);
    }

    /**
     * The value is trimmed first, so `$` needs no `D` modifier.
     */
    public static function parse(string $value): ?self
    {
        $value = trim($value);
        if (str_starts_with(strtolower($value), self::LONG_PREFIX)) {
            return self::hex(substr($value, \strlen(self::LONG_PREFIX)));
        }

        if (preg_match('/^[0-9a-f]{16}$/i', $value) === 1) {
            return self::hex($value);
        }

        return preg_match('/^\d{1,18}$/', $value) === 1 ? self::positive((int) $value) : null;
    }

    public function longForm(): string
    {
        return self::LONG_PREFIX . \sprintf('%016x', $this->id);
    }

    public function decimal(): string
    {
        return (string) $this->id;
    }

    private static function hex(string $hex): ?self
    {
        if (preg_match('/^[0-7][0-9a-f]{15}$/i', $hex) !== 1) {
            return null;
        }

        return self::positive((int) hexdec($hex));
    }

    private static function positive(int $id): ?self
    {
        return $id > 0 ? new self($id) : null;
    }
}
