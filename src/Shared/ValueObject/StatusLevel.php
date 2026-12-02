<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * Severity of a status chip in the top bar, from quiet to alarming.
 */
enum StatusLevel: string
{
    case Ok = 'ok';
    case Busy = 'busy';
    case Warn = 'warn';
    case Fail = 'fail';

    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Busy => 1,
            self::Warn => 2,
            self::Fail => 3,
        };
    }
}
