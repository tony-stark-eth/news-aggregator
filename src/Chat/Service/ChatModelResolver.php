<?php

declare(strict_types=1);

namespace App\Chat\Service;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ModelDiscoveryServiceInterface;
use App\Shared\AI\ValueObject\ModelId;

final readonly class ChatModelResolver implements ChatModelResolverInterface
{
    public function __construct(
        private ModelDiscoveryServiceInterface $modelDiscovery,
        private AiEndpoint $endpoint = new AiEndpoint(),
    ) {
    }

    public function resolveModel(): string
    {
        $chain = $this->resolveModelChain();

        return $chain[0] ?? $this->endpoint->primaryModel();
    }

    /**
     * @return list<non-empty-string>
     */
    public function resolveModelChain(): array
    {
        $models = $this->modelDiscovery->discoverToolCallingModels();

        /** @var list<non-empty-string> $modelIds */
        $modelIds = array_map(
            static fn (ModelId $m): string => $m->value,
            $models->toArray(),
        );

        if ($modelIds === []) {
            $modelIds = [$this->endpoint->primaryModel()];
        }

        // Append paid fallback as last resort (OpenRouter only)
        $paidFallbackModel = $this->endpoint->paidFallbackModel();
        if ($paidFallbackModel !== '') {
            $modelIds[] = $paidFallbackModel;
        }

        return $modelIds;
    }
}
