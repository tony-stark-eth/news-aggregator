<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Service;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ApiKeyAiAvailability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiKeyAiAvailability::class)]
final class ApiKeyAiAvailabilityTest extends TestCase
{
    /**
     * @return iterable<string, array{AiEndpoint, bool}>
     */
    public static function endpoints(): iterable
    {
        yield 'OpenRouter key' => [new AiEndpoint(openRouterApiKey: 'sk-or-v1-abc'), true];
        yield 'no key' => [new AiEndpoint(), false];
        yield 'blank key' => [new AiEndpoint(openRouterApiKey: "  \n"), false];
        yield 'own endpoint with a model, no key' => [new AiEndpoint(baseUrl: 'http://ollama:11434', models: 'llama3.2'), true];
        yield 'own endpoint without a model' => [new AiEndpoint(baseUrl: 'http://ollama:11434', openRouterApiKey: 'sk-or-v1-abc'), false];
    }

    #[DataProvider('endpoints')]
    public function testIsAvailableWithAKeyOrAnOwnEndpointModel(AiEndpoint $endpoint, bool $available): void
    {
        self::assertSame($available, new ApiKeyAiAvailability($endpoint)->isAvailable());
    }
}
