<?php

declare(strict_types=1);

namespace App\Shared\AI\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ApiKeyAiAvailability implements AiAvailabilityInterface
{
    public function __construct(
        #[Autowire('%env(string:default::OPENROUTER_API_KEY)%')]
        private string $openRouterApiKey,
    ) {
    }

    public function isAvailable(): bool
    {
        return trim($this->openRouterApiKey) !== '';
    }
}
