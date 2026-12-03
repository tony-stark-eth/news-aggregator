<?php

declare(strict_types=1);

namespace App\Shared\AI\Platform;

/**
 * Where AI requests go: OpenRouter (the default) or an own OpenAI-compatible endpoint (AI_BASE_URL), such as
 * Ollama, LM Studio, vLLM or llama.cpp. On an own endpoint the configured models replace OpenRouter's model names,
 * free-model list and paid fallback, and only AI_API_KEY is sent: the OpenRouter key never leaves for another host.
 */
final readonly class AiEndpoint
{
    public const string OPENROUTER_BASE_URL = 'https://openrouter.ai/api';

    public const string OPENROUTER_PRIMARY_MODEL = 'openrouter/free';

    /**
     * Free OpenRouter models tried after openrouter/free
     */
    public const array OPENROUTER_FALLBACK_MODELS = [
        'minimax/minimax-m2.5:free',
        'z-ai/glm-4.5-air:free',
        'openai/gpt-oss-120b:free',
        'qwen/qwen3.6-plus:free',
        'nvidia/nemotron-3-super-120b-a12b:free',
    ];

    private string $baseUrl;

    /**
     * @var list<non-empty-string>
     */
    private array $models;

    /**
     * @param string $baseUrl AI_BASE_URL: empty for OpenRouter; with or without a trailing /v1
     * @param string $apiKey AI_API_KEY: sent to the own endpoint only
     * @param string $models AI_MODELS: comma-separated chat models of the own endpoint, the first one is tried first
     * @param string $embeddingModel AI_EMBEDDING_MODEL: embedding model of the own endpoint, empty for none
     */
    public function __construct(
        string $baseUrl = '',
        #[\SensitiveParameter]
        private string $apiKey = '',
        #[\SensitiveParameter]
        private string $openRouterApiKey = '',
        string $models = '',
        private string $embeddingModel = '',
        private string $openRouterEmbeddingModel = '',
        private string $paidFallbackModel = '',
    ) {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $this->baseUrl = str_ends_with($baseUrl, '/v1') ? substr($baseUrl, 0, -3) : $baseUrl;
        $this->models = array_values(array_filter(
            array_map(trim(...), explode(',', $models)),
            static fn (string $model): bool => $model !== '',
        ));
    }

    /**
     * Whether requests go to an own endpoint instead of OpenRouter
     */
    public function isOwn(): bool
    {
        return $this->baseUrl !== '';
    }

    /**
     * Whether AI can be used: OpenRouter needs a key, an own endpoint needs at least one model.
     */
    public function isConfigured(): bool
    {
        return $this->isOwn() ? $this->models !== [] : trim($this->openRouterApiKey) !== '';
    }

    /**
     * Base URL without /v1; the clients append /v1/chat/completions and /v1/embeddings.
     */
    public function baseUrl(): string
    {
        return $this->isOwn() ? $this->baseUrl : self::OPENROUTER_BASE_URL;
    }

    /**
     * Scheme, host and port of the own endpoint, for display (no path, no credentials)
     */
    public function displayHost(): string
    {
        if (! $this->isOwn()) {
            return 'openrouter.ai';
        }

        $parts = parse_url($this->baseUrl);
        if ($parts === false || ! isset($parts['host'])) {
            return $this->baseUrl;
        }

        return ($parts['scheme'] ?? 'http') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    public function apiKey(): string
    {
        return $this->isOwn() ? $this->apiKey : $this->openRouterApiKey;
    }

    /**
     * The model a request starts with
     *
     * @return non-empty-string
     */
    public function primaryModel(): string
    {
        return $this->isOwn() && $this->models !== [] ? $this->models[0] : self::OPENROUTER_PRIMARY_MODEL;
    }

    /**
     * Models tried after the primary one, without the paid fallback
     *
     * @return list<non-empty-string>
     */
    public function fallbackModels(): array
    {
        return $this->isOwn() ? \array_slice($this->models, 1) : self::OPENROUTER_FALLBACK_MODELS;
    }

    /**
     * All chat models of the own endpoint in order; empty on OpenRouter, whose models are discovered
     *
     * @return list<non-empty-string>
     */
    public function configuredModels(): array
    {
        return $this->isOwn() ? $this->models : [];
    }

    /**
     * OPENROUTER_PAID_FALLBACK_MODEL; an own endpoint has no OpenRouter models, so it has none
     */
    public function paidFallbackModel(): string
    {
        return $this->isOwn() ? '' : trim($this->paidFallbackModel);
    }

    public function embeddingModel(): string
    {
        return trim($this->isOwn() ? $this->embeddingModel : $this->openRouterEmbeddingModel);
    }
}
