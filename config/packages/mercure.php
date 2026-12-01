<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Mercure\ProtocolVersion;

return static function (ContainerConfigurator $container): void {
    $container->extension('mercure', [
        'hubs' => [
            'default' => [
                'url' => '%env(default::MERCURE_URL)%',
                'public_url' => '%env(default::MERCURE_PUBLIC_URL)%',
                // The hub built into FrankenPHP (dunglas/mercure 0.21) speaks the 0.x protocol;
                // MercureBundle >= 0.6 defaults to 1.0, so pin it until the hub is upgraded.
                'protocol_version' => ProtocolVersion::Legacy,
                'jwt' => [
                    'secret' => '%env(default::MERCURE_JWT_SECRET)%',
                    'publish' => ['*'],
                ],
            ],
        ],
    ]);
};
