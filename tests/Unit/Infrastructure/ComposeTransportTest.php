<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A message routed to a transport that no worker consumes waits in the queue for ever, and
 * nothing reports it (#253 added async_background).
 */
#[CoversNothing]
final class ComposeTransportTest extends TestCase
{
    public function testTheBackgroundJobsHaveATransportOfTheirOwn(): void
    {
        self::assertContains('async_background', $this->transports());
    }

    #[DataProvider('provideComposeFiles')]
    public function testEveryTransportIsConsumedByExactlyOneWorker(string $file): void
    {
        $commands = $this->workerCommands($file);

        foreach ($this->transports() as $transport) {
            $consumers = array_filter(
                $commands,
                static fn (string $command): bool => preg_match('/(?<![\w-])' . preg_quote($transport, '/') . '(?![\w-])/', $command) === 1,
            );

            self::assertCount(1, $consumers, sprintf('%s: transport "%s" needs exactly one worker consuming it', $file, $transport));
        }
    }

    #[DataProvider('provideComposeFiles')]
    public function testTheEnrichmentWorkerTakesBackgroundJobsFirst(string $file): void
    {
        $command = $this->workerCommands($file)['enrichment-worker'] ?? '';

        // messenger:consume takes the next message from the first receiver that has one. The
        // backfills keep the background queue short; behind a never-empty enrichment queue it
        // would never get a turn
        self::assertMatchesRegularExpression('/messenger:consume async_background async_enrich\b/', $command);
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
     * The transports configured in config/packages/messenger.php.
     *
     * @return list<string>
     */
    private function transports(): array
    {
        $config = (string) file_get_contents(\dirname(__DIR__, 3) . '/config/packages/messenger.php');
        preg_match_all("/^\\s*'(async\\w*)' => \\[/m", $config, $matches);

        return $matches[1];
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
