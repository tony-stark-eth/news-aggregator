<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // Tests get their own index: they must not write test articles into the index the app
    // searches, and loading a large real index exhausts the memory limit of the test process.
    $indexDir = $container->env() === 'test' ? 'var/loupe_test' : 'var/loupe';

    $container->extension('cmsig_seal', [
        'schemas' => [
            'articles' => [
                'dir' => '%kernel.project_dir%/config/seal',
                'engine' => 'loupe',
            ],
        ],
        'engines' => [
            'loupe' => [
                'adapter' => 'loupe://%kernel.project_dir%/' . $indexDir,
            ],
        ],
    ]);
};
