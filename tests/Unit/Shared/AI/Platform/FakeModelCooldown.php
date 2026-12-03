<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use App\Shared\AI\Platform\ModelCooldownInterface;

final class FakeModelCooldown implements ModelCooldownInterface
{
    /**
     * @var array<string, int>
     */
    private array $cooledDown = [];

    /**
     * @param list<string> $coolingDown
     */
    public function __construct(
        private readonly array $coolingDown = [],
    ) {
    }

    public function isCoolingDown(string $key): bool
    {
        return \in_array($key, $this->coolingDown, true) || \array_key_exists($key, $this->cooledDown);
    }

    public function coolDown(string $key, int $seconds): void
    {
        $this->cooledDown[$key] = $seconds;
    }

    /**
     * @return array<string, int> seconds per key cooled down during the test
     */
    public function cooledDown(): array
    {
        return $this->cooledDown;
    }
}
