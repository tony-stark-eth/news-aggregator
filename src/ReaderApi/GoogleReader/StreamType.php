<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

enum StreamType: string
{
    case ReadingList = 'reading-list';
    case Read = 'read';
    case Starred = 'starred';
    case Feed = 'feed';
    case Label = 'label';
}
