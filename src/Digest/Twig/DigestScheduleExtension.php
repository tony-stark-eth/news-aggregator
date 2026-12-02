<?php

declare(strict_types=1);

namespace App\Digest\Twig;

use App\Digest\Service\DigestScheduleDescriberInterface;
use App\Digest\ValueObject\DigestSchedule;
use Twig\Attribute\AsTwigFunction;

final readonly class DigestScheduleExtension
{
    public function __construct(
        private DigestScheduleDescriberInterface $describer,
    ) {
    }

    #[AsTwigFunction(name: 'digest_schedule')]
    public function describe(string $expression): DigestSchedule
    {
        return $this->describer->describe($expression);
    }
}
