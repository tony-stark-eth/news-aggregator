<?php

declare(strict_types=1);

namespace App\Shared\Twig;

use Twig\Attribute\AsTwigFilter;

final class DurationExtension
{
    /**
     * 45 → "45 s", 300 → "5 min", 5400 → "1.5 h"; null → "–".
     */
    #[AsTwigFilter(name: 'duration_short')]
    public function durationShort(?int $seconds): string
    {
        if ($seconds === null) {
            return '–';
        }
        if ($seconds < 60) {
            return $seconds . ' s';
        }
        if ($seconds < 3600) {
            return round($seconds / 60) . ' min';
        }

        return round($seconds / 3600, 1) . ' h';
    }
}
