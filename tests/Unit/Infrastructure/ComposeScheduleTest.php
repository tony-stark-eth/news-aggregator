<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * A schedule only runs while a worker consumes its "scheduler_<name>" transport. Nothing fails
 * when no worker does: the tasks are silently never due (#250).
 */
#[CoversNothing]
final class ComposeScheduleTest extends TestCase
{
    public function testTheApplicationDefinesSchedules(): void
    {
        self::assertContains('fetch', $this->scheduleNames());
        self::assertContains('maintenance', $this->scheduleNames());
    }

    #[DataProvider('provideComposeFiles')]
    public function testEveryScheduleIsConsumedByExactlyOneWorker(string $file): void
    {
        $commands = $this->workerCommands($file);

        foreach ($this->scheduleNames() as $name) {
            $consumers = array_filter(
                $commands,
                static fn (string $command): bool => preg_match('/\bscheduler_' . preg_quote($name, '/') . '\b/', $command) === 1,
            );

            // Two consumers would run every task twice, the schedules hold no lock
            self::assertCount(1, $consumers, sprintf('%s: schedule "%s" needs exactly one worker consuming scheduler_%s', $file, $name, $name));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideComposeFiles(): iterable
    {
        yield 'development' => ['compose.override.yaml'];
        yield 'production' => ['compose.prod.yaml'];
    }

    /**
     * @return list<string>
     */
    private function scheduleNames(): array
    {
        $names = [];
        $files = new Finder()->files()->in(\dirname(__DIR__, 3) . '/src')->name('*.php')->contains('#[AsSchedule(');

        foreach ($files as $file) {
            preg_match_all('/#\[AsSchedule\(\s*(?:name:\s*)?\'([^\']+)\'/', $file->getContents(), $matches);
            $names = [...$names, ...$matches[1]];
        }

        sort($names);

        return $names;
    }

    /**
     * @return array<string, string>
     */
    private function workerCommands(string $file): array
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3) . '/' . $file);
        self::assertIsArray($config);
        $services = $config['services'] ?? null;
        self::assertIsArray($services);

        $commands = [];
        foreach ($services as $name => $service) {
            $raw = \is_array($service) ? ($service['command'] ?? '') : '';
            $command = \is_array($raw) ? implode(' ', array_filter($raw, \is_string(...))) : $raw;

            if (\is_string($command) && str_contains($command, 'messenger:consume')) {
                $commands[(string) $name] = $command;
            }
        }

        return $commands;
    }
}
