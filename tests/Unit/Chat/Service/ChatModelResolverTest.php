<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Service;

use App\Chat\Service\ChatModelResolver;
use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ModelDiscoveryServiceInterface;
use App\Shared\AI\ValueObject\ModelId;
use App\Shared\AI\ValueObject\ModelIdCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChatModelResolver::class)]
final class ChatModelResolverTest extends TestCase
{
    public function testResolveModelReturnsFirstDiscoveredModel(): void
    {
        $discovery = $this->createMock(ModelDiscoveryServiceInterface::class);
        $discovery->expects(self::once())->method('discoverToolCallingModels')
            ->willReturn(new ModelIdCollection([
                new ModelId('google/gemini-flash'),
                new ModelId('openai/gpt-4o-mini'),
            ]));

        $resolver = new ChatModelResolver($discovery);

        self::assertSame('google/gemini-flash', $resolver->resolveModel());
    }

    public function testResolveModelReturnsFallbackWhenNoModels(): void
    {
        $discovery = $this->createMock(ModelDiscoveryServiceInterface::class);
        $discovery->expects(self::once())->method('discoverToolCallingModels')
            ->willReturn(new ModelIdCollection([]));

        $resolver = new ChatModelResolver($discovery);

        self::assertSame('openrouter/free', $resolver->resolveModel());
    }

    public function testResolveModelChainReturnsAllDiscoveredModels(): void
    {
        $discovery = $this->createMock(ModelDiscoveryServiceInterface::class);
        $discovery->expects(self::once())->method('discoverToolCallingModels')
            ->willReturn(new ModelIdCollection([
                new ModelId('google/gemini-flash'),
                new ModelId('openai/gpt-4o-mini'),
                new ModelId('meta/llama-3'),
            ]));

        $resolver = new ChatModelResolver($discovery);

        self::assertSame(
            ['google/gemini-flash', 'openai/gpt-4o-mini', 'meta/llama-3'],
            $resolver->resolveModelChain(),
        );
    }

    public function testResolveModelChainReturnsFallbackWhenNoModels(): void
    {
        $discovery = $this->createMock(ModelDiscoveryServiceInterface::class);
        $discovery->expects(self::once())->method('discoverToolCallingModels')
            ->willReturn(new ModelIdCollection([]));

        $resolver = new ChatModelResolver($discovery);

        self::assertSame(['openrouter/free'], $resolver->resolveModelChain());
    }

    public function testThePaidFallbackOfOpenRouterComesLast(): void
    {
        $discovery = $this->createStub(ModelDiscoveryServiceInterface::class);
        $discovery->method('discoverToolCallingModels')->willReturn(new ModelIdCollection([new ModelId('a:free')]));

        $resolver = new ChatModelResolver($discovery, new AiEndpoint(openRouterApiKey: 'sk-or-key', paidFallbackModel: 'paid/model'));

        self::assertSame(['a:free', 'paid/model'], $resolver->resolveModelChain());
    }

    public function testAnOwnEndpointHasNoPaidFallbackAndFallsBackToItsFirstModel(): void
    {
        $discovery = $this->createStub(ModelDiscoveryServiceInterface::class);
        $discovery->method('discoverToolCallingModels')->willReturn(new ModelIdCollection([]));

        $resolver = new ChatModelResolver($discovery, new AiEndpoint(baseUrl: 'http://ollama:11434', models: 'qwen3:8b', paidFallbackModel: 'paid/model'));

        self::assertSame(['qwen3:8b'], $resolver->resolveModelChain());
        self::assertSame('qwen3:8b', $resolver->resolveModel());
    }
}
