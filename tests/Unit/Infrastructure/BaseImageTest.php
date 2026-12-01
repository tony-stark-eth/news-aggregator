<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The image was once built from the floating tag "dunglas/frankenphp:1-php8.4"; a plain rebuild
 * moved the Mercure hub to a new major version under the application (#256). The base image
 * names a FrankenPHP minor version and a PHP minor version, and the tools that need to know the
 * PHP version agree with it (#267).
 */
#[CoversNothing]
final class BaseImageTest extends TestCase
{
    public function testTheBaseImagePinsTheFrankenPhpAndThePhpMinorVersion(): void
    {
        self::assertMatchesRegularExpression(
            '/^\d+\.\d+(\.\d+)?-php\d+\.\d+(\.\d+)?(-[a-z]+)?$/',
            $this->baseImageTag(),
            'Dockerfile: the base image tag must name a FrankenPHP minor version and a PHP minor version, e.g. "1.14-php8.5"',
        );
    }

    public function testComposerRequiresThePhpVersionOfTheBaseImage(): void
    {
        $composer = json_decode((string) file_get_contents($this->path('composer.json')), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['require'] ?? null);

        self::assertSame('>=' . $this->phpMinorVersion(), $composer['require']['php'] ?? null);
    }

    public function testPhpStanAnalysesForThePhpVersionOfTheBaseImage(): void
    {
        [$major, $minor] = explode('.', $this->phpMinorVersion());

        self::assertStringContainsString(
            sprintf('phpVersion: %d%02d00', (int) $major, (int) $minor),
            (string) file_get_contents($this->path('phpstan.neon')),
        );
    }

    public function testRectorTargetsThePhpVersionOfTheBaseImage(): void
    {
        self::assertStringContainsString(
            sprintf('->withPhpSets(php%s: true)', str_replace('.', '', $this->phpMinorVersion())),
            (string) file_get_contents($this->path('rector.php')),
        );
    }

    private function phpMinorVersion(): string
    {
        self::assertSame(1, preg_match('/-php(\d+\.\d+)/', $this->baseImageTag(), $match));

        return $match[1];
    }

    private function baseImageTag(): string
    {
        $dockerfile = (string) file_get_contents($this->path('Dockerfile'));
        self::assertSame(
            1,
            preg_match('/^FROM dunglas\/frankenphp:(\S+) AS frankenphp_upstream$/m', $dockerfile, $match),
            'Dockerfile: no "FROM dunglas/frankenphp:<tag> AS frankenphp_upstream" line',
        );

        return $match[1];
    }

    private function path(string $file): string
    {
        return \dirname(__DIR__, 3) . '/' . $file;
    }
}
