<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// MCP server for assistants (docs/todo/package-13-mcp-server.md): streamable HTTP at /mcp behind the stateless
// firewall `mcp` (API token as Bearer header), tools in App\Mcp\.
return static function (ContainerConfigurator $container): void {
    $container->extension('mcp', [
        'servers' => [
            'default' => [
                'name' => 'news-aggregator',
                'version' => '1.0.0',
                'description' => 'The articles of a self-hosted News Aggregator: search, latest, full text.',
                'instructions' => 'Tools over the user\'s news feeds. Use search_articles for topics and events, '
                    . 'latest_articles for what is new (optionally one category, unread or bookmarked only) and '
                    . 'get_article with an id from either for the full text. Cite articles by title and url. '
                    . 'bookmark_article and mark_read change the user\'s own state; list_alert_rules and '
                    . 'create_alert_rule manage their alerts (keywords first, optionally an AI severity check); '
                    . 'recent_alert_matches shows what the alerts caught, latest_digest the newest digest as Markdown.',
                'registry' => ['App\\Mcp\\'],
                'http' => [
                    'path' => '/mcp',
                    // The DNS rebinding protection only lets localhost through; the app runs under any host name
                    // and every request needs an API token, which a rebinding page does not have.
                    'allowed_hosts' => false,
                ],
            ],
        ],
    ]);
};
