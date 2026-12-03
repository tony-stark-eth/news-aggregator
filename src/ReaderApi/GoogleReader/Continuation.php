<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

/**
 * The `c` parameter of a stream: the id of the last item of the previous page (keyset paging), in hex so clients
 * treat it as the opaque string it is.
 */
final readonly class Continuation
{
    public static function encode(int $lastId): string
    {
        return dechex($lastId);
    }

    public static function decode(?string $continuation): ?int
    {
        if ($continuation === null || preg_match('/^[0-9a-f]{1,15}$/D', $continuation) !== 1) {
            return null;
        }

        $id = (int) hexdec($continuation);

        return $id > 0 ? $id : null;
    }
}
