<?php

declare(strict_types=1);

use League\Bundle\OAuth2ServerBundle\LeagueOAuth2ServerBundle;
use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;
use Sylius\AdminMcpServerPlugin\SyliusAdminMcpServerPlugin;
use Symfony\AI\McpBundle\McpBundle;

/**
 * Shadow dependencies are ignored on purpose: like the sibling Sylius plugins, this one requires
 * `sylius/sylius` as an umbrella and uses whatever Symfony/Sylius components that pulls in,
 * rather than re-declaring each one directly. Flagging those would be the tool objecting to a
 * deliberate convention, not finding a real unused dependency.
 *
 * The tools for AI assistants are loaded only next to `sylius/admin-mcp-server-plugin`, which brings
 * the MCP SDK: a shop without it does not need the package.
 */
return (new Configuration())
    ->ignoreErrors([ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnPackageAndPaths('mcp/sdk', [__DIR__ . '/src/Mcp', __DIR__ . '/src/DependencyInjection'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreUnknownClasses([SyliusAdminMcpServerPlugin::class, McpBundle::class, LeagueOAuth2ServerBundle::class])
;
