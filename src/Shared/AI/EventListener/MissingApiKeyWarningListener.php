<?php

declare(strict_types=1);

namespace App\Shared\AI\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;

/**
 * Without an API key every AI step falls back to its rule-based counterpart and nothing fails,
 * so a key that did not reach the container goes unnoticed (#260). The worker that consumes the
 * enrichment queue says so once at start.
 */
final readonly class MissingApiKeyWarningListener
{
    public const string ENRICHMENT_TRANSPORT = 'async_enrich';

    public function __construct(
        private LoggerInterface $logger,
        private string $openRouterApiKey,
    ) {
    }

    #[AsEventListener]
    public function onWorkerStarted(WorkerStartedEvent $event): void
    {
        if ($this->openRouterApiKey !== '') {
            return;
        }

        $transports = $event->getWorker()->getMetadata()->getTransportNames();
        if (! \in_array(self::ENRICHMENT_TRANSPORT, $transports, true)) {
            return;
        }

        $this->logger->warning(
            'OPENROUTER_API_KEY is empty: articles are enriched by rules only, no embeddings are generated. Set the key in .env.local (development) or in the container environment (production).',
        );
    }
}
