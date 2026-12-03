<?php

declare(strict_types=1);

namespace App\Chat\Service;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\AI\ValueObject\ModelQualityCategory;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class EmbeddingService implements EmbeddingServiceInterface
{
    /**
     * Size of the article.embedding column (vector(2048)); a vector of another size cannot be stored.
     */
    public const int DIMENSIONS = 2048;

    public function __construct(
        private HttpClientInterface $httpClient,
        private EmbeddingBreakerInterface $breaker,
        private ModelQualityTrackerInterface $qualityTracker,
        private LoggerInterface $logger,
        private AiEndpoint $endpoint,
    ) {
    }

    public function getModel(): string
    {
        return $this->endpoint->embeddingModel();
    }

    public function embed(string $text): ?array
    {
        if (! $this->endpoint->isConfigured() || $this->getModel() === '') {
            $this->logger->debug('Embedding skipped: no AI endpoint or no embedding model configured');

            return null;
        }

        $trimmed = trim($text);
        if ($trimmed === '' || $this->breaker->isPaused($this->getModel())) {
            return null;
        }

        return $this->request($trimmed);
    }

    /**
     * @return list<float>|null
     */
    private function request(string $text): ?array
    {
        try {
            $apiKey = $this->endpoint->apiKey();
            $response = $this->httpClient->request('POST', $this->endpoint->baseUrl() . '/v1/embeddings', [
                'headers' => $apiKey !== '' ? [
                    'Authorization' => 'Bearer ' . $apiKey,
                ] : [],
                'json' => [
                    'model' => $this->getModel(),
                    'input' => $text,
                ],
            ]);

            /** @var array{data?: list<array{embedding?: list<float>}>} $data */
            $data = $response->toArray();
            $embedding = $data['data'][0]['embedding'] ?? null;
        } catch (\Throwable $e) {
            return $this->recordFailure($e->getMessage());
        }

        if (! \is_array($embedding) || $embedding === []) {
            return $this->recordFailure('Empty embedding response');
        }

        if (\count($embedding) !== self::DIMENSIONS) {
            $this->breaker->recordDimensionMismatch($this->getModel(), \count($embedding));

            return $this->recordFailure(\sprintf(
                'The model returned %d dimensions, the article.embedding column stores %d',
                \count($embedding),
                self::DIMENSIONS,
            ));
        }

        return $this->recordSuccess($embedding);
    }

    /**
     * @param list<float> $embedding
     *
     * @return list<float>
     */
    private function recordSuccess(array $embedding): array
    {
        $this->breaker->recordSuccess($this->getModel());
        $this->qualityTracker->recordAcceptance($this->getModel(), ModelQualityCategory::Embedding);
        $this->logger->debug('Generated embedding via {model} ({dimensions}d)', [
            'model' => $this->getModel(),
            'dimensions' => \count($embedding),
        ]);

        return $embedding;
    }

    private function recordFailure(string $reason): null
    {
        $this->breaker->recordFailure($this->getModel());
        $this->qualityTracker->recordRejection($this->getModel(), ModelQualityCategory::Embedding);
        $this->logger->warning('Embedding request failed for {model}: {error}', [
            'model' => $this->getModel(),
            'error' => $reason,
        ]);

        return null;
    }
}
