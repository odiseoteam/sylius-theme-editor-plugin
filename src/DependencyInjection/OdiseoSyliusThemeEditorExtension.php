<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection;

use Mcp\Capability\Attribute\McpTool;
use Sylius\Bundle\CoreBundle\DependencyInjection\PrependDoctrineMigrationsTrait;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class OdiseoSyliusThemeEditorExtension extends Extension implements PrependExtensionInterface
{
    use PrependDoctrineMigrationsTrait;

    /** The MCP server of the admin: its bundle and its name. */
    private const MCP_BUNDLE = 'SyliusAdminMcpServerPlugin';

    private const MCP_SERVER = 'sylius_admin';

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array<string, array<string, mixed>> $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $config = $this->withChoices($config);
        foreach (['groups', 'pages', 'block_types', 'section_types', 'core_sections', 'sources', 'theme_settings', 'color_schemes', 'fonts', 'theme_presets'] as $key) {
            $container->setParameter('odiseo_theme_editor.' . $key, $config[$key] ?? []);
        }

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');
        if (true === $config['mcp']['enabled'] && $this->hasMcpServer($container)) {
            $loader->load('integrations/mcp.yaml');
        }
    }

    /**
     * Fields that pick a color scheme or a font offer the configured ones, after their own. A font
     * field with options of its own, such as headings that follow the text, does not offer the
     * shop's font: it has nothing to set.
     *
     * @param array<string, array<string, mixed>> $config
     *
     * @return array<string, array<string, mixed>>
     */
    private function withChoices(array $config): array
    {
        // Fonts without a family are the shop's own.
        $choices = ['color_scheme' => [], 'font' => []];
        foreach ($config['color_schemes'] ?? [] as $code => $scheme) {
            $choices['color_scheme'][$code] = is_array($scheme) ? ($scheme['label'] ?? $code) : $code;
        }
        $shopFonts = [];
        foreach ($config['fonts'] ?? [] as $code => $font) {
            $choices['font'][$code] = is_array($font) ? ($font['label'] ?? $code) : $code;
            if (!is_array($font) || null === ($font['family'] ?? null)) {
                $shopFonts[] = $code;
            }
        }

        $withFamily = array_diff_key($choices['font'], array_flip($shopFonts));
        foreach (['block_types', 'section_types', 'theme_settings'] as $key) {
            foreach ($config[$key] ?? [] as $code => $definition) {
                if (is_array($definition)) {
                    $config[$key][$code] = self::fill($definition, $choices, $withFamily);
                }
            }
        }
        foreach ($config['core_sections'] ?? [] as $hook => $sections) {
            $filled = [];
            foreach (is_array($sections) ? $sections : [] as $name => $section) {
                $filled[$name] = is_array($section) ? self::fill($section, $choices, $withFamily) : $section;
            }
            $config['core_sections'][$hook] = $filled;
        }

        return $config;
    }

    /**
     * @param array<mixed> $definition something with fields
     * @param array<string, array<mixed>> $choices labels by code, by field type
     * @param array<mixed> $withFamily the fonts that set one
     *
     * @return array<mixed>
     */
    private static function fill(array $definition, array $choices, array $withFamily): array
    {
        $fields = $definition['fields'] ?? null;
        if (!is_array($fields)) {
            return $definition;
        }
        foreach ($fields as $name => $field) {
            $type = is_array($field) ? ($field['type'] ?? null) : null;
            if (is_array($field) && is_string($type) && isset($choices[$type])) {
                $own = is_array($field['options'] ?? null) ? $field['options'] : [];
                $field['options'] = $own + ('font' === $type && [] !== $own ? $withFamily : $choices[$type]);
                $fields[$name] = $field;
            }
        }
        $definition['fields'] = $fields;

        return $definition;
    }

    public function prepend(ContainerBuilder $container): void
    {
        $this->prependDoctrineMigrations($container);
        $this->prependMcpTools($container);
    }

    /**
     * Adds the tools to the MCP server of the admin. Only to one that is configured: naming it here
     * when it is not would create it, at an address nobody protects.
     */
    private function prependMcpTools(ContainerBuilder $container): void
    {
        if (!$this->hasMcpServer($container)) {
            return;
        }

        // Only this part, with its parameters: nobody has resolved them yet.
        $configs = array_map(static fn (array $config): mixed => $container->getParameterBag()->resolveValue(array_intersect_key($config, ['mcp' => true])), $container->getExtensionConfig($this->getAlias()));
        /** @var array{mcp: array{enabled: bool}} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);
        if (!$config['mcp']['enabled']) {
            return;
        }

        $isConfigured = false;
        foreach ($container->getExtensionConfig('mcp') as $mcp) {
            $servers = $mcp['servers'] ?? null;
            $server = is_array($servers) ? ($servers[self::MCP_SERVER] ?? null) : null;
            if (!is_array($server)) {
                continue;
            }
            $isConfigured = true;
            $registry = $server['registry'] ?? [];
            // It takes every tool already, and does not admit another name next to that.
            if (in_array('*', [...(array) $registry, ...(array) (is_array($registry) ? ($registry['tools'] ?? []) : [])], true)) {
                return;
            }
        }

        if ($isConfigured) {
            $container->prependExtensionConfig('mcp', ['servers' => [self::MCP_SERVER => ['registry' => ['tools' => ['Odiseo\\SyliusThemeEditorPlugin\\Mcp\\']]]]]);
        }
    }

    /** The attribute is looked for too: the SDK is still moving it between versions, and without it nothing would compile. */
    private function hasMcpServer(ContainerBuilder $container): bool
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return is_array($bundles) && isset($bundles[self::MCP_BUNDLE]) && class_exists(McpTool::class);
    }

    protected function getMigrationsNamespace(): string
    {
        return 'Odiseo\\SyliusThemeEditorPlugin\\Migrations';
    }

    protected function getMigrationsDirectory(): string
    {
        return '@OdiseoSyliusThemeEditorPlugin/src/Migrations';
    }

    /** @return array<string> */
    protected function getNamespacesOfMigrationsExecutedBefore(): array
    {
        return ['Sylius\\Bundle\\CoreBundle\\Migrations'];
    }
}
