<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Bottom tab bar and stacked tables below lg/md (docs/ux/audit-2026-12.md, UX-02 to UX-04).
 */
#[CoversNothing]
final class MobileLayoutTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideActiveTabs(): iterable
    {
        yield 'dashboard' => ['/', 'feed'];
        yield 'bookmarks' => ['/?bookmarkedOnly=1', 'saved'];
        yield 'chat' => ['/chat', 'ask'];
        yield 'sources' => ['/sources', 'system'];
        yield 'pipelines' => ['/settings/pipelines', 'system'];
        yield 'ai stats' => ['/stats/ai', 'system'];
        yield 'alerts' => ['/alerts', 'more'];
        yield 'digests' => ['/digests', 'more'];
        yield 'notifications' => ['/notifications', 'more'];
        yield 'mute rules' => ['/mute-rules', 'more'];
        yield 'api tokens' => ['/api-tokens', 'system'];
        yield 'search' => ['/search', 'more'];
    }

    #[DataProvider('provideActiveTabs')]
    public function testTheTabBarMarksTheSectionOfThePage(string $url, string $tab): void
    {
        $crawler = $this->loggedInClient()->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertCount(5, $crawler->filter('[data-tab-bar] [data-tab]'));
        self::assertSelectorExists(sprintf('[data-tab="%s"]', $tab));

        $highlighted = $crawler->filter('[data-tab-bar] [data-tab].text-primary');
        self::assertCount(1, $highlighted);
        self::assertSame($tab, $highlighted->attr('data-tab'));
    }

    public function testMoreOpensTheNavigationDrawer(): void
    {
        $this->loggedInClient()->request('GET', '/');

        self::assertSelectorExists('[data-tab="more"][for="nav-drawer"]');
        self::assertSelectorExists('input#nav-drawer');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTablePages(): iterable
    {
        yield 'sources' => ['/sources'];
        yield 'alerts' => ['/alerts'];
        yield 'digests' => ['/digests'];
        yield 'notifications' => ['/notifications'];
        yield 'ai stats' => ['/stats/ai'];
        yield 'pipelines' => ['/settings/pipelines'];
        yield 'mute rules' => ['/mute-rules'];
        yield 'api tokens' => ['/api-tokens'];
    }

    #[DataProvider('provideTablePages')]
    public function testEveryTableStacksOnPhonesAndLabelsItsCells(string $url): void
    {
        $crawler = $this->loggedInClient()->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('table:not(.table-stack)'), 'Every table needs .table-stack');
        $cells = $crawler->filter('table.table-stack tbody td');
        foreach ($cells as $cell) {
            self::assertInstanceOf(\DOMElement::class, $cell);
            self::assertTrue(
                $cell->hasAttribute('data-label') || $cell->hasAttribute('data-cell'),
                'Every cell of a stacked table needs data-label, or data-cell="primary|actions"',
            );
        }
    }

    private function loggedInClient(): KernelBrowser
    {
        $client = self::createClient();

        /** @var UserRepository $repository */
        $repository = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('test@example.com', 'hashed');
        }

        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);
        $client->loginUser($user);

        return $client;
    }
}
