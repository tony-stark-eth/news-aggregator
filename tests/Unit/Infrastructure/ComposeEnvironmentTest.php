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
        foreach ($this->workers($file) as $name => $service) {
            self::assertIsArray($service);
            $healthcheck = $service['healthcheck'] ?? null;
            $message = sprintf('%s: service "%s" inherits the Caddy healthcheck of the image and would always report unhealthy', $file, $name);
            self::assertIsArray($healthcheck, $message);
            // Either switched off or a check of its own that does not ask the Caddy admin endpoint
            if (($healthcheck['disable'] ?? false) !== true) {
                self::assertArrayHasKey('test', $healthcheck, $message);
                self::assertStringNotContainsString(':2019', (string) json_encode($healthcheck['test']), $message);
            }
        }
    }

    public function testTheWebHealthcheckReachesTheApplication(): void
    {
        $web = $this->services('compose.yaml')['php'] ?? null;
        self::assertIsArray($web);
        self::assertIsArray($web['healthcheck'] ?? null);
        $test = $web['healthcheck']['test'] ?? null;
        self::assertIsArray($test);

        $command = implode(' ', array_filter($test, \is_string(...)));

        // The production image has no curl
        self::assertSame(['CMD', 'php', '-r'], \array_slice($test, 0, 3));
        // http://localhost answers with a redirect to HTTPS; the "php" site is served over HTTP
        self::assertStringContainsString("'http://localhost/health'", $command);
        self::assertStringContainsString("'header' => 'Host: php'", $command);
        self::assertStringContainsString('php:80', $this->environmentOf($web)['SERVER_NAME'] ?? '');
    }

    #[DataProvider('provideWorkerComposeFiles')]
    public function testWorkersStartWhenTheWebContainerIsHealthy(string $file): void
    {
        // The web container migrates the database and creates the queue tables; workers that start
        // next to it on a new installation race for the same tables and one of them fails
        foreach ($this->workers($file) as $name => $service) {
            self::assertIsArray($service);
            self::assertSame(
                [
                    'php' => [
                        'condition' => 'service_healthy',
                    ],
                ],
                $service['depends_on'] ?? null,
                sprintf('%s: service "%s" must wait for a healthy php service', $file, $name),
            );
        }
    }

    public function testProductionContainersReceiveTheSettingsFile(): void
    {
        // The production image contains no .env.local: what Compose does not pass does not exist
        $services = $this->services('compose.prod.yaml');
        self::assertCount(4, $services);

        foreach ($services as $name => $service) {
            self::assertIsArray($service);
            self::assertSame(
                ['${APP_ENV_FILE:-.env.local}'],
                $service['env_file'] ?? null,
                sprintf('compose.prod.yaml: service "%s" must receive the settings file', $name),
            );
            // A settings file copied from .env.example says APP_ENV=dev; "environment" wins
            self::assertSame('prod', $this->environmentOf($service)['APP_ENV'] ?? null, sprintf('service "%s"', $name));
        }
    }

    public function testProductionRefusesToStartWithoutItsSecrets(): void
    {
        $web = $this->environmentOf($this->services('compose.prod.yaml')['php'] ?? null);

        self::assertStringStartsWith('${APP_SECRET:?', $web['APP_SECRET'] ?? '');
        // An empty key makes the Mercure hub, and with it the web server, fail at start
        self::assertStringStartsWith('${CADDY_MERCURE_JWT_SECRET:?', $web['MERCURE_PUBLISHER_JWT_KEY'] ?? '');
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
     * @return non-empty-array<string, mixed> the messenger worker services of a compose file
     */
    private function workers(string $file): array
    {
        $workers = array_filter(
            $this->services($file),
            fn (mixed $service): bool => str_contains($this->commandOf($service), 'messenger:consume'),
        );
        self::assertNotSame([], $workers, sprintf('%s defines no messenger workers', $file));

        return $workers;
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
