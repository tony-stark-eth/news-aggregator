<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Panther\PantherTestCase;

#[CoversNothing]
final class NavigationE2ETest extends PantherTestCase
{
    use LogsInTrait;

    public function testEverySidebarPageHasTheTopBarAndMarksItsItem(): void
    {
        $client = self::logIn();

        $pages = [
            '/sources' => 'sources',
            '/alerts' => 'alerts',
            '/notifications' => 'notifications',
            '/mute-rules' => 'mute',
            '/digests' => 'digests',
            '/search' => 'search',
            '/stats/ai' => 'ai',
            '/settings' => 'settings',
            '/settings/pipelines' => 'pipeline',
            '/?bookmarkedOnly=1' => 'bookmarks',
        ];
        foreach ($pages as $page => $item) {
            $client->request('GET', $page);
            self::assertSelectorExists('#topbar', sprintf('Page %s should have the top bar', $page));
            self::assertSelectorExists(
                sprintf('[data-nav-item="%s"][aria-current="page"]', $item),
                sprintf('Page %s should mark the sidebar item "%s"', $page, $item),
            );
        }
    }

    public function testPipelineStatusChipsLoadIntoTheTopBar(): void
    {
        $client = self::logIn();

        // htmx loads the chips after the page (PipelineStatusChipsController); the feed chip is always there
        $client->waitFor('#pipeline-status [data-status-chip="sources"]');
        self::assertSelectorExists('#pipeline-status a[href="/settings/pipelines"]');
    }

    public function testSidebarCollapseIsKeptAcrossPages(): void
    {
        $client = self::logIn();

        $client->executeScript("document.querySelector('[data-sidebar-toggle]').click()");
        self::assertTrue($client->executeScript("return document.documentElement.classList.contains('sidebar-collapsed')"));

        // The inline script of base.html.twig applies the stored state before the first paint
        $client->request('GET', '/sources');
        self::assertTrue($client->executeScript("return document.documentElement.classList.contains('sidebar-collapsed')"));
        self::assertSame('false', $client->executeScript("return document.querySelector('[data-sidebar-toggle]').getAttribute('aria-expanded')"));

        $client->executeScript("document.querySelector('[data-sidebar-toggle]').click()");
        self::assertFalse($client->executeScript("return document.documentElement.classList.contains('sidebar-collapsed')"));
    }

    public function testSettingsPageIsSplitIntoSections(): void
    {
        $client = self::logIn();

        $client->request('GET', '/settings');
        foreach (['account', 'reading', 'ai', 'notifications', 'system'] as $section) {
            self::assertSelectorExists(sprintf('section#%s[data-settings-section]', $section));
        }
        self::assertSelectorExists('#account [data-theme-choice="dark"]');
        self::assertSelectorExists('#ai [data-privacy-summary]');
    }

    public function testLoginPageHasNoAppChrome(): void
    {
        $client = self::createPantherClient([
            'external_base_uri' => 'https://localhost',
        ]);
        $client->request('GET', '/logout');
        $client->request('GET', '/login');

        self::assertSelectorNotExists('#topbar');
        self::assertSelectorNotExists('[data-sidebar]');
        self::assertSelectorExists('input[name="_username"]');
    }
}
