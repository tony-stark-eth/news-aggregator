<?php

declare(strict_types=1);

namespace App\Shared\AI\Platform;

use App\Shared\AI\Service\ModelCallRecorderInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Bridge\Generic\Factory as GenericFactory;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Builds the platform behind every AI call from the configured endpoint: the bundle's OpenRouter platform by
 * default, a generic OpenAI-compatible one when AI_BASE_URL is set.
 */
final readonly class AiPlatformFactory
{
    public function __construct(
        private AiEndpoint $endpoint,
        private PlatformInterface $openRouterPlatform,
        private HttpClientInterface $httpClient,
        private ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    public function platform(): PlatformInterface
    {
        if (! $this->endpoint->isOwn()) {
            return $this->openRouterPlatform;
        }

        $apiKey = $this->endpoint->apiKey();

        return GenericFactory::createPlatform(
            $this->endpoint->baseUrl(),
            $apiKey !== '' ? $apiKey : null,
            $this->httpClient,
            eventDispatcher: $this->eventDispatcher,
            name: 'own',
        );
    }

    /**
     * The failover chain of the endpoint: on OpenRouter openrouter/free, the free models and the optional paid
     * model; on an own endpoint the configured models in order.
     */
    public function failover(
        PlatformInterface $innerPlatform,
        LoggerInterface $logger,
        QueueDepthServiceInterface $queueDepthService,
        int $queueAccelerateThreshold,
        int $queueSkipFreeThreshold,
        ModelCooldownInterface $cooldown,
        ModelCallRecorderInterface $callRecorder,
        ClockInterface $clock,
    ): ModelFailoverPlatform {
        return new ModelFailoverPlatform(
            $innerPlatform,
            $this->endpoint->fallbackModels(),
            $this->endpoint->paidFallbackModel(),
            $logger,
            $queueDepthService,
            $queueAccelerateThreshold,
            $queueSkipFreeThreshold,
            $cooldown,
            $this->endpoint->isOwn() ? $this->endpoint->primaryModel() : '',
            $callRecorder,
            $clock,
        );
    }
}
