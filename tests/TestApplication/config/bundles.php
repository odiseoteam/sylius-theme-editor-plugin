<?php

declare(strict_types=1);

$bundles = [
    DAMA\DoctrineTestBundle\DAMADoctrineTestBundle::class => ['test' => true],
    Odiseo\SyliusThemeEditorPlugin\OdiseoSyliusThemeEditorPlugin::class => ['all' => true],
];

// Optional: `composer require --dev sylius/admin-mcp-server-plugin` is enough to try the tools for AI assistants.
if (class_exists(Sylius\AdminMcpServerPlugin\SyliusAdminMcpServerPlugin::class)) {
    $bundles += [
        League\Bundle\OAuth2ServerBundle\LeagueOAuth2ServerBundle::class => ['all' => true],
        Sylius\AdminMcpServerPlugin\SyliusAdminMcpServerPlugin::class => ['all' => true],
        Symfony\AI\McpBundle\McpBundle::class => ['all' => true],
    ];
}

return $bundles;
