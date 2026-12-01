<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('scheduler', [
        // Leaving this unset is deprecated since Symfony 8.2 (default flips to true in 9.0).
        // false keeps the current behaviour: scheduled messages are handled by the scheduler
        // worker itself instead of being routed to the Messenger transport of their class.
        'use_messenger_routing' => false,
    ]);
};
