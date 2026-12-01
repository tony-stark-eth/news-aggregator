<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Yaml\Yaml;

/**
 * Every process that publishes to the Mercure hub must use the hub address and signing secret of
 * the web container. A worker that falls back to another default logs a warning per article and
 * the browser never receives the update (#246).
 */
#[CoversNothing]
final class ComposeMercureTest extends TestCase
{
    private const array PUBLISHER_VARIABLES = ['MERCURE_URL', 'MERCURE_JWT_SECRET'];

    public function testTheInternalHubAddressIsPlainHttpOnTheComposeNetwork(): void
    {
        // Caddy serves the "php" host name on port 80 only; https://php has no certificate
        self::assertSame('http://php/.well-known/mercure', $this->defaultOf($this->webEnvironment()['MERCURE_URL'] ?? ''));
    }

    public function testTheDotenvDefaultMatchesTheComposeDefault(): void
    {
        $defaults = new Dotenv()->parse((string) file_get_contents($this->path('.env')), '.env');

        self::assertSame($this->defaultOf($this->webEnvironment()['MERCURE_URL'] ?? ''), $defaults['MERCURE_URL'] ?? null);
        self::assertSame($this->defaultOf($this->webEnvironment()['MERCURE_PUBLIC_URL'] ?? ''), $defaults['MERCURE_PUBLIC_URL'] ?? null);
    }

    public function testThePublicHubAddressDoesNotDependOnHostNameOrPort(): void
    {
        $publicUrl = $this->webEnvironment()['MERCURE_PUBLIC_URL'] ?? '';

        // A path is resolved by the browser against the page origin; SERVER_NAME may hold several names
        self::assertStringStartsWith('/', $this->defaultOf($publicUrl));
        self::assertStringNotContainsString('SERVER_NAME', $publicUrl);
        self::assertStringNotContainsString('PORT', $publicUrl);
    }

    #[DataProvider('provideWorkerComposeFiles')]
    public function testEveryWorkerPublishesWithTheHubAddressAndSecretOfTheWebContainer(string $file): void
    {
        $web = $this->webEnvironment();
        $workers = $this->workers($file);
        self::assertNotSame([], $workers, sprintf('%s defines no messenger workers', $file));

        foreach ($workers as $name => $environment) {
            foreach (self::PUBLISHER_VARIABLES as $variable) {
                self::assertArrayHasKey($variable, $web);
                self::assertSame(
                    $web[$variable],
                    $environment[$variable] ?? null,
                    sprintf('%s: service "%s" must set %s exactly like the php service in compose.yaml', $file, $name, $variable),
                );
            }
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
     * @return array<string, string>
     */
    private function webEnvironment(): array
    {
        return $this->environmentOf($this->services('compose.yaml')['php'] ?? null);
    }

    /**
     * @return array<string, array<string, string>> environment per messenger worker service
     */
    private function workers(string $file): array
    {
        $workers = [];
        foreach ($this->services($file) as $name => $service) {
            if (str_contains($this->commandOf($service), 'messenger:consume')) {
                $workers[$name] = $this->environmentOf($service);
            }
        }

        return $workers;
    }

    /**
     * Resolves "${NAME:-default}" to its default; any other value is returned unchanged.
     */
    private function defaultOf(string $value): string
    {
        if (preg_match('/^\$\{\w+:-(.*)\}$/', $value, $matches) === 1) {
            return $matches[1];
        }

        return $value;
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
