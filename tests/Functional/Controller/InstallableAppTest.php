<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * The installable app (PWA): manifest, service worker (public/sw.js), offline page and the parts of the layout
 * that assets/ts/pwa.ts drives.
 */
#[CoversNothing]
final class InstallableAppTest extends WebTestCase
{
    public function testEveryManifestShortcutOpensAPageOfTheApp(): void
    {
        $manifest = $this->manifest();
        self::assertIsArray($manifest['shortcuts'] ?? null);
        self::assertNotSame([], $manifest['shortcuts']);

        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        foreach ($manifest['shortcuts'] as $shortcut) {
            self::assertIsArray($shortcut);
            self::assertIsString($shortcut['url'] ?? null);
            $path = (string) parse_url($shortcut['url'], \PHP_URL_PATH);

            // Throws when no route matches
            $route = $router->match($path);
            self::assertArrayHasKey('_route', $route, $shortcut['url']);
        }
    }

    public function testEveryIconOfTheManifestExists(): void
    {
        // App icons and shortcut icons alike
        preg_match_all('/"src":\s*"([^"]+)"/', (string) file_get_contents($this->public('/manifest.json')), $icons);
        self::assertGreaterThanOrEqual(4, \count($icons[1]));

        foreach (array_unique($icons[1]) as $src) {
            self::assertFileExists($this->public($src));
        }
    }

    public function testTheServiceWorkerPrecachesFilesThatExist(): void
    {
        $worker = (string) file_get_contents($this->public('/sw.js'));
        self::assertSame(1, preg_match('/const PRECACHE = \\[OFFLINE_URL, ([^\\]]*)\\];/', $worker, $match));
        self::assertSame(1, preg_match("/const OFFLINE_URL = '([^']+)';/", $worker, $offline));

        $files = [$offline[1]];
        preg_match_all("/'([^']+)'/", $match[1], $quoted);
        array_push($files, ...$quoted[1]);
        foreach ($files as $file) {
            self::assertFileExists($this->public($file));
        }
    }

    public function testTheOfflinePageNeedsNothingFromTheServer(): void
    {
        $page = (string) file_get_contents($this->public('/offline.html'));

        // The favicon is precached; anything else would fail without a connection
        self::assertDoesNotMatchRegularExpression('/<(script|img)[^>]+src=|<link[^>]+stylesheet/i', $page);
        self::assertStringContainsString('No connection to the server', $page);
    }

    public function testTheLayoutOffersTheInstallationAndAnOfflineNotice(): void
    {
        $client = self::createClient();
        /** @var UserRepository $repository */
        $repository = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('pwa@example.com', 'hashed');
        }

        // Every page behind the firewall needs ROLE_ADMIN; another test may have left a user without it
        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/sources');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="manifest"][href="/manifest.json"]');
        // Both stay hidden until assets/ts/pwa.ts shows them
        self::assertSame('', $crawler->filter('[data-install-app]')->attr('hidden'));
        self::assertSame('', $crawler->filter('[data-offline-notice]')->attr('hidden'));
        self::assertSame('Install app', trim($crawler->filter('[data-install-app] button')->text()));
        // public/sw.js finds the notice by this exact text to show it on a kept copy
        self::assertStringContainsString('data-offline-notice hidden', (string) $client->getResponse()->getContent());
    }

    /**
     * @return array<mixed>
     */
    private function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents($this->public('/manifest.json')), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);

        return $manifest;
    }

    private function public(string $path): string
    {
        return \dirname(__DIR__, 3) . '/public' . $path;
    }
}
