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
    }
}
