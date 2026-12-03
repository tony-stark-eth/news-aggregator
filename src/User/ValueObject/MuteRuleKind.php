<?php

declare(strict_types=1);

namespace App\User\ValueObject;

enum MuteRuleKind: string
{
    case Keyword = 'keyword';
    case Source = 'source';
    case Category = 'category';

    public function label(): string
    {
        return match ($this) {
            self::Keyword => 'Keyword',
            self::Source => 'Source',
            self::Category => 'Category',
        };
    }
}
