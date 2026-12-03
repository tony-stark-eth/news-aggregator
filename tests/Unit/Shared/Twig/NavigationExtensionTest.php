<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Twig;

use App\Shared\Service\SettingsServiceInterface;
use App\Shared\Twig\NavigationExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(NavigationExtension::class)]
final class NavigationExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, ?string}>
     */
    public static function activeItemProvider(): iterable
    {
        yield 'dashboard' => ['app_dashboard', false, 'dashboard'];
        yield 'bookmark filter of the dashboard' => ['app_dashboard', true, 'bookmarks'];
        yield 'story page belongs to the feed' => ['app_story', false, 'dashboard'];
        yield 'mark story read belongs to the feed' => ['app_story_read', false, 'dashboard'];
        yield 'search' => ['app_search', false, 'search'];
        yield 'chat' => ['app_chat', false, 'chat'];
        yield 'alert form belongs to alerts' => ['app_alerts_edit', false, 'alerts'];
        yield 'digests' => ['app_digests', false, 'digests'];
        yield 'digest log' => ['app_digests_log_view', false, 'digests'];
        yield 'notifications' => ['app_notifications', false, 'notifications'];
        yield 'mute rules' => ['app_mute_rules_delete', false, 'mute'];
        yield 'api tokens' => ['app_api_tokens_create', false, 'tokens'];
        yield 'OPML import belongs to sources' => ['app_sources_import_opml', false, 'sources'];
        yield 'pipeline' => ['app_pipelines', false, 'pipeline'];
        yield 'ai stats' => ['app_ai_stats', false, 'ai'];
        yield 'settings' => ['app_settings', false, 'settings'];
        yield 'bookmark parameter outside the dashboard' => ['app_search', true, 'search'];
        yield 'a prefix without separator is another route' => ['app_sourcesx', false, null];
        yield 'login' => ['app_login', false, null];
        yield 'no route' => ['', false, null];
    }

    #[DataProvider('activeItemProvider')]
    public function testActiveItem(string $route, bool $bookmarkedOnly, ?string $expected): void
    {
        self::assertSame($expected, NavigationExtension::activeItem($route, $bookmarkedOnly));
    }

    public function testGlobalsDescribeTheCurrentRequest(): void
    {
        $request = new Request(query: [
            'q' => 'climate',
            'bookmarkedOnly' => '1',
        ]);
        $request->attributes->set('_route', 'app_dashboard');
        $stack = new RequestStack([$request]);
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getSentimentSlider')->willReturn(4);

        $globals = new NavigationExtension($stack, $settings)->getGlobals();

        self::assertSame([
            'nav' => [
                'activeItem' => 'bookmarks',
                'searchQuery' => 'climate',
                'sentimentSlider' => 4,
            ],
        ], $globals);
    }

    public function testGlobalsWithoutRequest(): void
    {
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getSentimentSlider')->willReturn(0);

        $globals = new NavigationExtension(new RequestStack(), $settings)->getGlobals();

        self::assertSame([
            'nav' => [
                'activeItem' => null,
                'searchQuery' => null,
                'sentimentSlider' => 0,
            ],
        ], $globals);
    }
}
