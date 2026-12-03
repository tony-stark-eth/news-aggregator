<?php

declare(strict_types=1);

namespace App\Shared\AI\Service;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\ValueObject\ModelId;
use App\Shared\AI\ValueObject\ModelIdCollection;

/**
 * On an own endpoint the models are configured (AI_MODELS), not discovered: OpenRouter's model list says nothing
 * about them. On OpenRouter the discovery runs as before.
 */
final readonly class ConfiguredModelDiscovery implements ModelDiscoveryServiceInterface
{
    public function __construct(
        private ModelDiscoveryServiceInterface $inner,
        private AiEndpoint $endpoint,
    ) {
    }

    public function discoverFreeModels(): ModelIdCollection
    {
        return $this->endpoint->isOwn() ? $this->configured() : $this->inner->discoverFreeModels();
    }

    public function discoverToolCallingModels(): ModelIdCollection
    {
        return $this->endpoint->isOwn() ? $this->configured() : $this->inner->discoverToolCallingModels();
    }

    private function configured(): ModelIdCollection
    {
        return new ModelIdCollection(array_map(
            static fn (string $model): ModelId => new ModelId($model),
            $this->endpoint->configuredModels(),
        ));
    }
}
