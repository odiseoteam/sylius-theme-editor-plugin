<?php

declare(strict_types=1);

use Sylius\AdminMcpServerPlugin\SyliusAdminMcpServerPlugin;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    if (class_exists(SyliusAdminMcpServerPlugin::class)) {
        $routes->import('@SyliusAdminMcpServerPlugin/config/routes.yaml');
    }
};
