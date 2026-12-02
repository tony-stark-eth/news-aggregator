<?php

declare(strict_types=1);

namespace App\Digest\Service;

use App\Digest\ValueObject\DigestSchedule;

interface DigestScheduleDescriberInterface
{
    public function describe(string $expression): DigestSchedule;
}
