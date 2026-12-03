<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use App\Shared\AI\Platform\AiEndpoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AiEndpoint::class)]
final class AiEndpointTest extends TestCase
{
    public function testWithoutABaseUrlEverythingGoesToOpenRouter(): void
    {
        $endpoint = new AiEndpoint(
            apiKey: 'own-key',
            openRouterApiKey: 'sk-or-key',
            models: 'llama3.2',
            embeddingModel: 'nomic-embed-text',
            openRouterEmbeddingModel: ' nvidia/embed:free ',
            paidFallbackModel: ' google/gemini-2.5-flash-lite ',
        );

        self::assertFalse($endpoint->isOwn());
        self::assertTrue($endpoint->isConfigured());
        self::assertSame('https://openrouter.ai/api', $endpoint->baseUrl());
        self::assertSame('openrouter.ai', $endpoint->displayHost());
        self::assertSame('sk-or-key', $endpoint->apiKey());
        self::assertSame('openrouter/free', $endpoint->primaryModel());
        self::assertSame(AiEndpoint::OPENROUTER_FALLBACK_MODELS, $endpoint->fallbackModels());
        self::assertSame([], $endpoint->configuredModels());
        self::assertSame('google/gemini-2.5-flash-lite', $endpoint->paidFallbackModel());
        self::assertSame('nvidia/embed:free', $endpoint->embeddingModel());
    }

    public function testOpenRouterWithoutAKeyIsNotConfigured(): void
    {
        self::assertFalse(new AiEndpoint(openRouterApiKey: ' ')->isConfigured());
    }

    public function testAnOwnEndpointUsesItsModelsAndNeverTheOpenRouterKey(): void
    {
        $endpoint = new AiEndpoint(
            baseUrl: ' http://ollama:11434/ ',
            openRouterApiKey: 'sk-or-key',
            models: ' qwen3:8b , ,llama3.2 ',
            embeddingModel: 'nomic-embed-text',
            openRouterEmbeddingModel: 'nvidia/embed:free',
            paidFallbackModel: 'google/gemini-2.5-flash-lite',
        );

        self::assertTrue($endpoint->isOwn());
        self::assertTrue($endpoint->isConfigured());
        self::assertSame('http://ollama:11434', $endpoint->baseUrl());
        self::assertSame('', $endpoint->apiKey());
        self::assertSame('qwen3:8b', $endpoint->primaryModel());
        self::assertSame(['llama3.2'], $endpoint->fallbackModels());
        self::assertSame(['qwen3:8b', 'llama3.2'], $endpoint->configuredModels());
        self::assertSame('', $endpoint->paidFallbackModel());
        self::assertSame('nomic-embed-text', $endpoint->embeddingModel());
    }

    public function testAnOwnEndpointSendsItsOwnKey(): void
    {
        self::assertSame('own-key', new AiEndpoint(baseUrl: 'http://llm:8080', apiKey: 'own-key', openRouterApiKey: 'sk-or-key')->apiKey());
    }

    public function testAnOwnEndpointWithoutModelsIsNotConfigured(): void
    {
        $endpoint = new AiEndpoint(baseUrl: 'http://ollama:11434', openRouterApiKey: 'sk-or-key', models: ' , ');

        self::assertFalse($endpoint->isConfigured());
        self::assertSame('openrouter/free', $endpoint->primaryModel());
        self::assertSame([], $endpoint->fallbackModels());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function baseUrls(): iterable
    {
        yield 'plain' => ['http://ollama:11434', 'http://ollama:11434'];
        yield 'trailing /v1' => ['http://ollama:11434/v1', 'http://ollama:11434'];
        yield 'trailing /v1/' => ['https://llm.example.org/openai/v1/', 'https://llm.example.org/openai'];
        yield 'path kept' => ['https://llm.example.org/openai', 'https://llm.example.org/openai'];
    }

    #[DataProvider('baseUrls')]
    public function testTheBaseUrlLosesATrailingV1(string $configured, string $expected): void
    {
        self::assertSame($expected, new AiEndpoint(baseUrl: $configured)->baseUrl());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displayHosts(): iterable
    {
        yield 'host and port' => ['http://ollama:11434/v1', 'http://ollama:11434'];
        yield 'credentials and path dropped' => ['https://user:secret@llm.example.org/openai', 'https://llm.example.org'];
        yield 'no scheme' => ['ollama:11434', 'http://ollama:11434'];
        yield 'not a URL' => ['http:///nothing', 'http:///nothing'];
        yield 'no host' => ['llm-host/openai', 'llm-host/openai'];
    }

    #[DataProvider('displayHosts')]
    public function testTheDisplayHostShowsNoPathOrCredentials(string $configured, string $expected): void
    {
        self::assertSame($expected, new AiEndpoint(baseUrl: $configured)->displayHost());
    }
}
