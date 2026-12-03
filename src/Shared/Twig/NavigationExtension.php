<?php

declare(strict_types=1);

namespace App\Shared\Twig;

use App\Shared\Service\SettingsServiceInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

final class NavigationExtension extends AbstractExtension implements GlobalsInterface
{
    /**
     * Route name (or prefix of a route family, e.g. app_sources for app_sources_edit) => sidebar item.
     */
    private const array ITEMS = [
        // The story page (and its "Mark story read") belongs to the feed its badge was on
        'app_story' => 'dashboard',
        'app_search' => 'search',
        'app_chat' => 'chat',
        'app_alerts' => 'alerts',
        'app_digests' => 'digests',
        'app_notifications' => 'notifications',
        'app_mute_rules' => 'mute',
        'app_sources' => 'sources',
        'app_pipelines' => 'pipeline',
        'app_ai_stats' => 'ai',
        'app_settings' => 'settings',
        'app_api_tokens' => 'tokens',
    ];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly SettingsServiceInterface $settingsService,
    ) {
    }

    public function getGlobals(): array
    {
        $request = $this->requestStack->getCurrentRequest();
        $route = $request?->attributes->getString('_route', '') ?? '';

        return [
            'nav' => [
                'activeItem' => self::activeItem($route, $request?->query->getBoolean('bookmarkedOnly') ?? false),
                'searchQuery' => $request?->query->getString('q', ''),
                'sentimentSlider' => $this->settingsService->getSentimentSlider(),
            ],
        ];
    }

    /**
     * The sidebar item a page belongs to; the bookmark filter of the dashboard is the "Bookmarks" item.
     */
    public static function activeItem(string $route, bool $bookmarkedOnly): ?string
    {
        if ($route === 'app_dashboard') {
            return $bookmarkedOnly ? 'bookmarks' : 'dashboard';
        }

        foreach (self::ITEMS as $prefix => $item) {
            if ($route === $prefix || str_starts_with($route, $prefix . '_')) {
                return $item;
            }
        }

        return null;
    }
}
