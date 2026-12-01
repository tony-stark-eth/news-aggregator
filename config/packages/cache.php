<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // The "app" cache stores to the filesystem by default.
    // The data in this cache should persist between deploys.
    // Unique name of your app: used to compute stable namespaces for cache keys.
    // 'prefix_seed' => 'your_vendor_name/app_name',

    // Redis:
    // 'app' => 'cache.adapter.redis',
    // 'default_redis_provider' => 'redis://localhost',

    // APCu (not recommended with heavy random-write workloads):
    // 'app' => 'cache.adapter.apcu',

    // Namespaced pools use the above "app" backend by default:
    // 'pools' => ['my.dedicated.cache' => []],

    $container->extension('framework', [
        'cache' => [
            'pools' => [
                // Scheduler checkpoints. Kept in PostgreSQL so they survive cache:clear,
                // worker restarts and container rebuilds.
                'scheduler_state.cache' => [
                    'adapter' => 'cache.adapter.doctrine_dbal',
                ],
                // State shared between containers: the embedding breaker is tripped by the
                // enrichment worker and read by the backfill that the worker runs (#253)
                'shared_state.cache' => [
                    'adapter' => 'cache.adapter.doctrine_dbal',
                ],
            ],
        ],
    ]);
};
