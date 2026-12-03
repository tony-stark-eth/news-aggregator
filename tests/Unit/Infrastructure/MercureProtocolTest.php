<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Hub, bundle and browser must speak the same Mercure protocol (1.0). A mismatch does not break
 * the build: the hub answers 400 or 401 at runtime and the updates silently stop (#256).
 */
#[CoversNothing]
final class MercureProtocolTest extends TestCase
{
    public function testTheHubTrustsTheIssuerTheAppSignsWith(): void
    {
        self::assertSame(1, preg_match('/^\s*issuer\s+(\S+)\s*\{/m', $this->read('frankenphp/Caddyfile'), $hub));
        self::assertSame(1, preg_match("/'iss'\s*=>\s*'([^']+)'/", $this->read('config/packages/mercure.php'), $app));

        self::assertSame($hub[1], $app[1]);
    }

    public function testTheHubDoesNotRunInCompatibilityMode(): void
    {
        $caddyfile = $this->read('frankenphp/Caddyfile');

        self::assertStringNotContainsString('protocol_version_compatibility', $caddyfile);
        // The pre-1.0 key directives only work in compatibility mode
        self::assertDoesNotMatchRegularExpression('/^\s*(publisher|subscriber)_jwt\s/m', $caddyfile);
        self::assertStringNotContainsString('ProtocolVersion::Legacy', $this->read('config/packages/mercure.php'));
    }

    #[DataProvider('provideSubscriberSources')]
    public function testSubscribersUseTheMatchParameter(string $file): void
    {
        $source = $this->read($file);

        // A 1.0 hub rejects "topic=" with 400 Bad Request
        self::assertStringContainsString("searchParams.append('match',", $source);
        self::assertStringNotContainsString("searchParams.append('topic',", $source);
    }

    /**
     * An event type the dashboard does not know is dropped without a trace (story badges, package 15).
     */
    public function testTheDashboardHandlesEveryArticleEventType(): void
    {
        $publisher = $this->read('src/Article/Mercure/MercurePublisherService.php');
        preg_match_all("/(?:'type' => |buildArticlePayload\\(\\\$article, )'([a-z-]+)'/", $publisher, $matches);
        self::assertSame(['created', 'enriched', 'story-updated'], $matches[1]);

        $dashboard = $this->read('assets/ts/mercure-updates.ts');
        foreach ($matches[1] as $type) {
            self::assertStringContainsString(\sprintf("data.type === '%s'", $type), $dashboard);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSubscriberSources(): iterable
    {
        yield 'dashboard' => ['assets/ts/mercure-updates.ts'];
        yield 'chat' => ['assets/ts/chat.ts'];
    }

    private function read(string $file): string
    {
        $content = file_get_contents(\dirname(__DIR__, 3) . '/' . $file);
        self::assertIsString($content);

        return $content;
    }
}
