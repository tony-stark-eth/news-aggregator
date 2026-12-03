<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// The HTTP endpoint of each MCP server in config/packages/mcp.php (/mcp).
return static function (RoutingConfigurator $routes): void {
    $routes->import('.', 'mcp');
};
