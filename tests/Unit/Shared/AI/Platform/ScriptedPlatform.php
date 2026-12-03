<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Test\MockPlatformFactory;
use Symfony\Component\Clock\MockClock;

/**
 * Answers each model with its scripted text or throws its scripted exception, and records the models asked.
 */
final class ScriptedPlatform implements PlatformInterface
{
    /**
     * @var list<string>
     */
    private array $invoked = [];

    /**
     * @param array<string, string|\RuntimeException> $script
     * @param array<string, float> $delays seconds the clock advances before a model answers
     */
    public function __construct(
        private readonly array $script,
        private readonly ?MockClock $clock = null,
        private readonly array $delays = [],
    ) {
    }

    /**
     * @throws \RuntimeException the scripted exception of the model
     */
    public function invoke(string|Model $model, array|string|object $input, array $options = []): DeferredResult
    {
        $name = $model instanceof Model ? $model->getName() : $model;
        $this->invoked[] = $name;
        $answer = $this->script[$name] ?? throw new \LogicException(\sprintf('Model %s was not expected', $name));
        $this->clock?->sleep($this->delays[$name] ?? 0);
        if ($answer instanceof \RuntimeException) {
            throw $answer;
        }

        return MockPlatformFactory::createPlatform($answer)->invoke($name, $input);
    }

    public function getModelCatalog(): ModelCatalogInterface
    {
        return MockPlatformFactory::createPlatform('')->getModelCatalog();
    }

    /**
     * @return list<string>
     */
    public function invoked(): array
    {
        return $this->invoked;
    }
}
