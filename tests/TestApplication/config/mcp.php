<?php

declare(strict_types=1);

use Sylius\AdminMcpServerPlugin\SyliusAdminMcpServerPlugin;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    if (class_exists(SyliusAdminMcpServerPlugin::class)) {
        $container->import('@SyliusAdminMcpServerPlugin/config/config.yaml');
    }
};
