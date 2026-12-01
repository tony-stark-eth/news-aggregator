<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Yaml\Yaml;

/**
 * A variable that Compose puts into a container wins over Symfony Dotenv, even as an empty string.
 * The development workers once received OPENROUTER_API_KEY="" whenever the stack was started
 * without "--env-file .env.local" and silently enriched by rules only (#260).
 */
#[CoversNothing]
final class ComposeEnvironmentTest extends TestCase
{
    /**
     * Values that differ between host and container or between containers, so Compose must set them.
     */
    private const array CONTAINER_SPECIFIC = ['APP_ENV', 'DATABASE_URL', 'MERCURE_URL', 'MERCURE_JWT_SECRET'];

    public function testDevelopmentServicesLeaveApplicationSettingsToDotenv(): void
    {
        $dotenv = new Dotenv()->parse((string) file_get_contents($this->path('.env')), '.env');
        $services = $this->services('compose.override.yaml');
        self::assertNotSame([], $services);

        foreach ($services as $name => $service) {
            $passed = array_keys($this->environmentOf($service));
            $shadowed = array_diff(array_intersect($passed, array_keys($dotenv)), self::CONTAINER_SPECIFIC);

            self::assertSame(
                [],
                array_values($shadowed),
                sprintf('compose.override.yaml: service "%s" passes settings that .env.local can no longer override', $name),
            );
        }
    }

    #[DataProvider('provideWorkerComposeFiles')]
    public function testWorkersDoNotInheritTheWebServerHealthcheck(string $file): void
    {
        $workers = array_filter(
            $this->services($file),
            fn (mixed $service): bool => str_contains($this->commandOf($service), 'messenger:consume'),
        );
        self::assertNotSame([], $workers, sprintf('%s defines no messenger workers', $file));

        foreach ($workers as $name => $service) {
            self::assertIsArray($service);
            self::assertSame(
                [
                    'disable' => true,
                ],
                $service['healthcheck'] ?? null,
                sprintf('%s: service "%s" inherits the Caddy healthcheck of the image and would always report unhealthy', $file, $name),
            );
        }
    }

    public function testTheWebHealthcheckReachesTheApplication(): void
    {
        $web = $this->services('compose.yaml')['php'] ?? null;
        self::assertIsArray($web);
        self::assertIsArray($web['healthcheck'] ?? null);
        $test = $web['healthcheck']['test'] ?? null;
        self::assertIsArray($test);

        // http://localhost answers with a redirect to HTTPS, which "curl -f" accepts as healthy
        self::assertContains('Host: php', $test);
        self::assertContains('http://localhost/health', $test);
        self::assertStringContainsString('php:80', $this->environmentOf($web)['SERVER_NAME'] ?? '');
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
    private function services(string $file): array
    {
        $config = Yaml::parseFile($this->path($file));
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
     * @return array<string, string>
     */
    private function environmentOf(mixed $service): array
    {
        if (! \is_array($service) || ! \is_array($service['environment'] ?? null)) {
            return [];
        }

        $environment = [];
        foreach ($service['environment'] as $name => $value) {
            if (\is_string($value)) {
                $environment[(string) $name] = $value;
            }
        }

        return $environment;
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

    private function path(string $file): string
    {
        return \dirname(__DIR__, 3) . '/' . $file;
    }
}
