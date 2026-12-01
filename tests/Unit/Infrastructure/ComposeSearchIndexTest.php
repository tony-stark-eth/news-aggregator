<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every container that runs application code writes to the search index (Doctrine listener on
 * Article). They must all mount the same volume, otherwise each one keeps a private index and
 * the web container never sees what the workers indexed (#249).
 */
#[CoversNothing]
final class ComposeSearchIndexTest extends TestCase
{
    private const string INDEX_VOLUME = 'loupe_data:/app/var/loupe';

    private const int MIN_PHP_MEMORY_LIMIT_MB = 256;

    public function testWebContainerMountsTheIndexVolume(): void
    {
        self::assertContains(self::INDEX_VOLUME, $this->volumesOf($this->services('compose.yaml')['php'] ?? null));
    }

    #[DataProvider('provideWorkerComposeFiles')]
    public function testEveryWorkerMountsTheIndexVolume(string $file): void
    {
        $workers = $this->workers($file);
        self::assertNotSame([], $workers, sprintf('%s defines no messenger workers', $file));

        foreach ($workers as $name => $service) {
            self::assertContains(self::INDEX_VOLUME, $this->volumesOf($service), sprintf('%s: service "%s" does not mount the search index volume', $file, $name));
        }
    }

    /**
     * Loupe keeps its vocabulary in memory while indexing; PHP's default limit of 128M is not
     * enough for an index of a few thousand full-text articles.
     */
    #[DataProvider('provideWorkerComposeFiles')]
    public function testEveryWorkerRaisesThePhpMemoryLimitAboveItsGracefulLimit(string $file): void
    {
        foreach ($this->workers($file) as $name => $service) {
            $command = $this->commandOf($service);

            self::assertSame(1, preg_match('/memory_limit=(\d+)M/', $command, $hard), sprintf('%s: service "%s" sets no PHP memory_limit', $file, $name));
            self::assertSame(1, preg_match('/--memory-limit=(\d+)M/', $command, $soft), sprintf('%s: service "%s" sets no --memory-limit', $file, $name));
            self::assertGreaterThanOrEqual(self::MIN_PHP_MEMORY_LIMIT_MB, (int) $hard[1]);
            self::assertGreaterThan((int) $soft[1], (int) $hard[1], sprintf('%s: service "%s" would hit the PHP limit before stopping gracefully', $file, $name));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWorkerComposeFiles(): iterable
    {
        yield 'development' => ['compose.override.yaml'];
        yield 'production' => ['compose.prod.yaml'];
    }

    /**
     * @return array<string, mixed>
     */
    private function workers(string $file): array
    {
        return array_filter(
            $this->services($file),
            fn (mixed $service): bool => str_contains($this->commandOf($service), 'messenger:consume'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function services(string $file): array
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3) . '/' . $file);
        self::assertIsArray($config);
        $services = $config['services'] ?? null;
        self::assertIsArray($services);

        $named = [];
        foreach ($services as $name => $service) {
            $named[(string) $name] = $service;
        }

        return $named;
    }

    /**
     * @return list<string>
     */
    private function volumesOf(mixed $service): array
    {
        if (! \is_array($service) || ! \is_array($service['volumes'] ?? null)) {
            return [];
        }

        return array_values(array_filter($service['volumes'], \is_string(...)));
    }

    private function commandOf(mixed $service): string
    {
        if (! \is_array($service)) {
            return '';
        }

        $command = $service['command'] ?? '';
        if (\is_array($command)) {
            return implode(' ', array_filter($command, \is_string(...)));
        }

        return \is_string($command) ? $command : '';
    }
}
