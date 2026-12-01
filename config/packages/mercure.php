<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('mercure', [
        'hubs' => [
            'default' => [
                'url' => '%env(default::MERCURE_URL)%',
                'public_url' => '%env(default::MERCURE_PUBLIC_URL)%',
                'jwt' => [
                    'secret' => '%env(default::MERCURE_JWT_SECRET)%',
                    'publish' => ['*'],
                    // Protocol 1.0 tokens are OAuth 2.0 access tokens (RFC 9068). "iss" must equal the
                    // issuer in frankenphp/Caddyfile; "aud" is added by the bundle (the hub URL).
                    'claims' => [
                        'iss' => 'https://news-aggregator.internal',
                        'sub' => 'news-aggregator',
                        'client_id' => 'news-aggregator',
                    ],
                ],
            ],
        ],
    ]);
};
