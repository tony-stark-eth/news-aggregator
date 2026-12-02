<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Panther\PantherTestCase;

#[CoversNothing]
final class SearchE2ETest extends PantherTestCase
{
    use LogsInTrait;

    public function testSearchPage(): void
    {
        $client = self::logIn();

        $client->request('GET', '/search?q=nonexistent_xyz');
        self::assertSelectorTextContains('body', 'No results');
        // One search field per page: the page's own, not the top bar's
        self::assertSelectorNotExists('#topbar form[role="search"]');
        self::assertSelectorExists('#search-form input[name="q"]');
    }

    public function testCategoryFilterNarrowsTheSearchAndOffersAWayBack(): void
    {
        $client = self::logIn();

        $client->request('GET', '/search?q=nonexistent_xyz&category=tech');
        self::assertSelectorExists('[data-search-category="tech"][aria-current="true"]');
        self::assertSelectorTextContains('[data-empty-state]', 'Search all categories');
        // The hidden field keeps the category while typing
        self::assertSame('tech', $client->executeScript("return document.querySelector('input[name=\"category\"]').value"));
    }
}
