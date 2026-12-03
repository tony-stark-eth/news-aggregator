<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Service;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ConfiguredModelDiscovery;
use App\Shared\AI\Service\ModelDiscoveryServiceInterface;
use App\Shared\AI\ValueObject\ModelId;
use App\Shared\AI\ValueObject\ModelIdCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredModelDiscovery::class)]
final class ConfiguredModelDiscoveryTest extends TestCase
{
    public function testOnOpenRouterTheDiscoveryRuns(): void
    {
        $free = new ModelIdCollection([new ModelId('a:free')]);
        $tools = new ModelIdCollection([new ModelId('b:free')]);
        $inner = $this->createMock(ModelDiscoveryServiceInterface::class);
        $inner->expects(self::once())->method('discoverFreeModels')->willReturn($free);
        $inner->expects(self::once())->method('discoverToolCallingModels')->willReturn($tools);

        $discovery = new ConfiguredModelDiscovery($inner, new AiEndpoint(openRouterApiKey: 'sk-or-key'));

        self::assertSame($free, $discovery->discoverFreeModels());
        self::assertSame($tools, $discovery->discoverToolCallingModels());
    }

    public function testOnAnOwnEndpointTheConfiguredModelsAreReturnedWithoutDiscovery(): void
    {
        $inner = $this->createMock(ModelDiscoveryServiceInterface::class);
        $inner->expects(self::never())->method(self::anything());

        $discovery = new ConfiguredModelDiscovery($inner, new AiEndpoint(baseUrl: 'http://ollama:11434', models: 'qwen3:8b,llama3.2'));

        self::assertSame(['qwen3:8b', 'llama3.2'], $this->ids($discovery->discoverFreeModels()));
        self::assertSame(['qwen3:8b', 'llama3.2'], $this->ids($discovery->discoverToolCallingModels()));
    }

    /**
     * @return list<string>
     */
    private function ids(ModelIdCollection $models): array
    {
        return array_values(array_map(static fn (ModelId $model): string => $model->value, $models->toArray()));
    }
}
