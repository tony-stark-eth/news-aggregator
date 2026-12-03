<?php

declare(strict_types=1);

namespace App\Shared\AI\Service;

use App\Shared\AI\Platform\AiEndpoint;

/**
 * AI is available with an OpenRouter key, or with an own endpoint (AI_BASE_URL) and at least one model.
 */
final readonly class ApiKeyAiAvailability implements AiAvailabilityInterface
{
    public function __construct(
        private AiEndpoint $endpoint,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->endpoint->isConfigured();
    }
}
