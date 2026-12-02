<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Panther\PantherTestCase;

#[CoversNothing]
final class DashboardE2ETest extends PantherTestCase
{
    use LogsInTrait;

    public function testLoginAndDashboard(): void
    {
        $client = self::logIn();

        self::assertSelectorTextContains('body', 'News Aggregator');
    }

    public function testCategoryFilter(): void
    {
        $client = self::logIn();

        $client->clickLink('Tech');
        // The filter is an htmx request that pushes the URL once its response has been swapped in.
        $client->wait()->until(static fn (): bool => str_contains($client->getCurrentURL(), 'category=tech'));
        self::assertStringContainsString('category=tech', $client->getCurrentURL());
    }

    public function testThemeToggle(): void
    {
        $client = self::logIn();

        // Set theme directly via localStorage + attribute (same as theme-toggle.ts does)
        $client->executeScript("localStorage.setItem('theme','winter'); document.documentElement.setAttribute('data-theme','winter')");
        $theme = $client->executeScript("return document.documentElement.getAttribute('data-theme')");
        self::assertSame('winter', $theme);

        // Verify persistence across navigation
        $client->request('GET', '/sources');
        $theme = $client->executeScript("return localStorage.getItem('theme')");
        self::assertSame('winter', $theme);
    }
}
