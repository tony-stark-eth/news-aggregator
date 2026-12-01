<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'secret' => '%env(APP_SECRET)%',
        // Note that the session will be started ONLY if you read or write from it.
        'session' => [
            'enabled' => true,
            'isolate_attributes' => true,
        ],
        // 'esi' => ['enabled' => true],
        // 'fragments' => ['enabled' => true],
    ]);

    if ($container->env() === 'test') {
        $container->extension('framework', [
            'test' => true,
        ]);
    }
};
