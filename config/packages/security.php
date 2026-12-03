<?php

declare(strict_types=1);

use App\User\Entity\User;
use App\User\Security\ApiTokenHandler;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

return static function (ContainerConfigurator $container): void {
    // https://symfony.com/doc/current/security.html#registering-the-user-hashing-passwords
    // https://symfony.com/doc/current/security.html#loading-the-user-the-user-provider
    $container->extension('security', [
        'password_hashers' => [
            PasswordAuthenticatedUserInterface::class => [
                'algorithm' => 'auto',
            ],
        ],
        'providers' => [
            'app_user_provider' => [
                'entity' => [
                    'class' => User::class,
                    'property' => 'email',
                ],
            ],
        ],
        'firewalls' => [
            'dev' => [
                'pattern' => '^/(_profiler(/|$)|(_wdt|assets|build)/)',
                'security' => false,
            ],
            // Outgoing feeds: read-only API tokens (docs/todo/package-11-outgoing-feeds.md), no session
            'feeds' => [
                'pattern' => '^/feeds/',
                'stateless' => true,
                'provider' => 'app_user_provider',
                'access_token' => [
                    'token_handler' => ApiTokenHandler::class,
                    'token_extractors' => ['header', 'query_string'],
                ],
            ],
            // MCP server for assistants (docs/todo/package-13-mcp-server.md): the same tokens, header only
            'mcp' => [
                'pattern' => '^/mcp(/|$)',
                'stateless' => true,
                'provider' => 'app_user_provider',
                'access_token' => [
                    'token_handler' => ApiTokenHandler::class,
                    'token_extractors' => ['header'],
                ],
            ],
            'main' => [
                'lazy' => true,
                'provider' => 'app_user_provider',
                'user_checker_on_refresh' => true,
                'form_login' => [
                    'login_path' => 'app_login',
                    'check_path' => 'app_login',
                ],
                'logout' => [
                    'path' => 'app_logout',
                ],
            ],
        ],
        // Note: Only the *first* matching rule is applied
        'access_control' => [
            [
                'path' => '^/health$',
                'roles' => 'PUBLIC_ACCESS',
            ],
            [
                'path' => '^/login',
                'roles' => 'PUBLIC_ACCESS',
            ],
            [
                'path' => '^/',
                'roles' => 'ROLE_ADMIN',
            ],
        ],
    ]);
    // In the test env (framework.test), password hashers default to their lowest cost (Symfony 8.2).
};
