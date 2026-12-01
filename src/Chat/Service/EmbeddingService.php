<?php

declare(strict_types=1);

namespace App\Chat\Service;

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
        private string $model,
        #[\SensitiveParameter]
        private string $openRouterApiKey = '',
    ) {
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function embed(string $text): ?array
    {
        if ($this->openRouterApiKey === '') {
            $this->logger->debug('Embedding skipped: no OpenRouter API key configured');

            return null;
        }

        $trimmed = trim($text);
        if ($trimmed === '' || $this->breaker->isPaused($this->model)) {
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
            $response = $this->httpClient->request('POST', 'https://openrouter.ai/api/v1/embeddings', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->openRouterApiKey,
                ],
                'json' => [
                    'model' => $this->model,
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
        $this->breaker->recordSuccess($this->model);
        $this->qualityTracker->recordAcceptance($this->model, ModelQualityCategory::Embedding);
        $this->logger->debug('Generated embedding via {model} ({dimensions}d)', [
            'model' => $this->model,
            'dimensions' => \count($embedding),
        ]);

        return $embedding;
    }

    private function recordFailure(string $reason): null
    {
        $this->breaker->recordFailure($this->model);
        $this->qualityTracker->recordRejection($this->model, ModelQualityCategory::Embedding);
        $this->logger->warning('Embedding request failed for {model}: {error}', [
            'model' => $this->model,
            'error' => $reason,
        ]);

        return null;
    }
}
