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

        // Wait for the tab, then click it in the page: a WebDriver click can land on the sticky top bar
        // when the tab is scrolled under it
        $client->waitFor('a[hx-get*="category=tech"]');
        $client->executeScript("document.querySelector('a[hx-get*=\"category=tech\"]').click()");
        // The filter is an htmx request that pushes the URL once its response has been swapped in.
        $client->wait()->until(static fn (): bool => str_contains($client->getCurrentURL(), 'category=tech'));
        self::assertStringContainsString('category=tech', $client->getCurrentURL());
    }

    public function testShowSegmentMarksTheChosenFilter(): void
    {
        $client = self::logIn();

        $client->waitFor('[data-feed-segment="unread"]');
        self::assertSelectorExists('[data-feed-segment="all"][aria-current="true"]');

        // The response swaps the segment out of band, so the pressed state follows the request
        $client->executeScript("document.querySelector('[data-feed-segment=\"unread\"]').click()");
        $client->waitFor('[data-feed-segment="unread"][aria-current="true"]');
        self::assertSelectorNotExists('[data-feed-segment="all"][aria-current="true"]');

        // Bulk read asks first
        $confirm = $client->executeScript("return document.querySelector('[data-mark-all-read]').getAttribute('hx-confirm')");
        self::assertIsString($confirm);
        self::assertStringContainsString('every unread article', $confirm);
    }

    public function testMoodControlNamesTheValueWhileItMoves(): void
    {
        $client = self::logIn();

        $client->waitFor('[data-mood-button]');
        // Only the label: the stored value changes 300ms later, so stay below that
        $label = $client->executeScript(<<<'JS'
            const range = document.getElementById('sentiment-slider');
            range.value = '-7';
            range.dispatchEvent(new Event('input', { bubbles: true }));
            const label = document.querySelector('[data-mood-value]').textContent
                + '|' + document.querySelector('[data-mood-effect]').textContent
                + '|' + range.getAttribute('aria-valuetext');
            range.value = '0';
            range.dispatchEvent(new Event('input', { bubbles: true }));
            return label;
            JS);

        self::assertSame("Tense \u{2212}7|Moves tense articles up and hides upbeat ones.|Tense \u{2212}7", $label);
    }

    public function testThemeToggle(): void
    {
        $client = self::logIn();

        // "Light" pins the light theme (assets/ts/theme-toggle.ts); the menu entry sits in a closed dropdown.
        $client->executeScript("document.querySelector('[data-theme-choice=\"light\"]').click()");
        self::assertSame('control-light', $client->executeScript("return document.documentElement.getAttribute('data-theme')"));
        self::assertSame('light', $client->executeScript("return localStorage.getItem('theme')"));

        // The inline script of base.html.twig applies the stored choice on the next page.
        $client->request('GET', '/sources');
        self::assertSame('control-light', $client->executeScript("return document.documentElement.getAttribute('data-theme')"));

        // "System" removes the attribute, so daisyUI follows prefers-color-scheme.
        $client->executeScript("document.querySelector('[data-theme-choice=\"system\"]').click()");
        self::assertNull($client->executeScript("return document.documentElement.getAttribute('data-theme')"));
        self::assertSame('system', $client->executeScript("return localStorage.getItem('theme')"));
    }

    public function testLegacyThemeIsMappedToLightOrDark(): void
    {
        $client = self::logIn();

        // A stock theme stored before the redesign ("night") becomes the dark theme.
        $client->executeScript("localStorage.setItem('theme','night')");
        $client->request('GET', '/sources');
        self::assertSame('control-dark', $client->executeScript("return document.documentElement.getAttribute('data-theme')"));
        self::assertSame('dark', $client->executeScript("return localStorage.getItem('theme')"));
    }
}
