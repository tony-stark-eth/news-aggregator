<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\PantherTestCase;

/**
 * Keyboard shortcuts beyond the reader (assets/ts/keyboard-shortcuts.ts).
 */
#[CoversNothing]
final class KeyboardShortcutsE2ETest extends PantherTestCase
{
    use LogsInTrait;

    public function testQuestionMarkOpensTheListOfShortcuts(): void
    {
        $client = self::logIn();
        $client->waitFor('[data-shortcuts-dialog]');

        $this->press($client, '?');

        self::assertTrue($client->executeScript("return document.querySelector('[data-shortcuts-dialog]').open"));
    }

    public function testGThenSOpensTheSavedArticles(): void
    {
        $client = self::logIn();
        $client->waitFor('[data-shortcuts-dialog]');

        $this->press($client, 'g');
        $this->press($client, 's');

        $client->wait()->until(static fn (): bool => str_contains($client->getCurrentURL(), 'bookmarkedOnly=1'));
        self::assertStringContainsString('bookmarkedOnly=1', $client->getCurrentURL());
    }

    public function testSlashGoesToTheSearchFieldButNotWhileTyping(): void
    {
        $client = self::logIn();
        $client->waitFor('[data-shortcuts-dialog]');

        $this->press($client, '/');
        self::assertSame('q', $client->executeScript('return document.activeElement.name'));

        // Typed into the field, "g" is a letter
        $this->press($client, 'g');
        $this->press($client, 's');
        self::assertStringNotContainsString('bookmarkedOnly', $client->getCurrentURL());
    }

    private function press(Client $client, string $key): void
    {
        // Sent to the focused element, as a real key press would be
        $client->executeScript(
            'const t = document.activeElement || document.body;'
            . 't.dispatchEvent(new KeyboardEvent("keydown", { key: arguments[0], bubbles: true, cancelable: true }));',
            [$key],
        );
    }
}
