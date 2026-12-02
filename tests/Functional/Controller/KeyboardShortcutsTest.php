<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The list of keyboard shortcuts (components/_shortcuts_dialog.html.twig), which also holds the "g" targets of
 * assets/ts/keyboard-shortcuts.ts.
 */
#[CoversNothing]
final class KeyboardShortcutsTest extends WebTestCase
{
    public function testEveryGoTargetHasItsOwnKeyAndAPage(): void
    {
        $client = self::createClient();
        /** @var UserRepository $repository */
        $repository = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('keys@example.com', 'hashed');
        }

        // Every page behind the firewall needs ROLE_ADMIN; another test may have left a user without it
        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/sources');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('dialog[data-shortcuts-dialog]');
        self::assertSelectorExists('[data-shortcuts-open]');

        $keys = $crawler->filter('[data-shortcut-go]')->each(static fn (Crawler $link): string => (string) $link->attr('data-shortcut-go'));
        self::assertContains('s', $keys);
        self::assertSame($keys, array_unique($keys));

        foreach ($crawler->filter('[data-shortcut-go]')->links() as $link) {
            $client->request('GET', $link->getUri());
            self::assertResponseIsSuccessful($link->getUri());
        }
    }

    public function testTheSignInPageHasNoShortcuts(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertSelectorNotExists('[data-shortcuts-dialog]');
    }
}
