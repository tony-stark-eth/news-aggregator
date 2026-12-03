<?php

declare(strict_types=1);

namespace App\Shared\Util;

final class Percentile
{
    /**
     * Nearest-rank percentile of sorted values, null for none.
     *
     * @param list<int> $sorted
     */
    public static function nearestRank(array $sorted, int $percent): ?int
    {
        if ($sorted === []) {
            return null;
        }

        $rank = (int) ceil($percent / 100 * \count($sorted));

        return $sorted[max(1, $rank) - 1];
    }
}
