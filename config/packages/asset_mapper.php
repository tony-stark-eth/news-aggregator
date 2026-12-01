<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'asset_mapper' => [
            'paths' => ['assets/'],
            // missing_import_mode defaults to "strict" in debug mode and "warn" otherwise (Symfony 8.2).
            // Only consider JavaScript package versions released at least 7 days ago.
            'minimum_release_age' => 604800,
        ],
    ]);
};
