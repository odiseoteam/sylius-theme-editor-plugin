<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection;

use Sylius\Bundle\CoreBundle\DependencyInjection\PrependDoctrineMigrationsTrait;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class OdiseoSyliusThemeEditorExtension extends Extension implements PrependExtensionInterface
{
    use PrependDoctrineMigrationsTrait;

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array<string, array<string, mixed>> $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $config = $this->withChoices($config);
        foreach (['groups', 'pages', 'block_types', 'section_types', 'core_sections', 'sources', 'theme_settings', 'color_schemes'] as $key) {
            $container->setParameter('odiseo_theme_editor.' . $key, $config[$key] ?? []);
        }

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');
    }

    /**
     * Fields that pick a color scheme offer the configured ones.
     *
     * @param array<string, array<string, mixed>> $config
     *
     * @return array<string, array<string, mixed>>
     */
    private function withChoices(array $config): array
    {
        $schemes = [];
        foreach ($config['color_schemes'] ?? [] as $code => $scheme) {
            $schemes[$code] = is_array($scheme) ? ($scheme['label'] ?? $code) : $code;
        }

        foreach (['block_types', 'section_types', 'theme_settings'] as $key) {
            foreach ($config[$key] ?? [] as $code => $definition) {
                if (is_array($definition)) {
                    $config[$key][$code] = self::fill($definition, $schemes);
                }
            }
        }
        foreach ($config['core_sections'] ?? [] as $hook => $sections) {
            $filled = [];
            foreach (is_array($sections) ? $sections : [] as $name => $section) {
                $filled[$name] = is_array($section) ? self::fill($section, $schemes) : $section;
            }
            $config['core_sections'][$hook] = $filled;
        }

        return $config;
    }

    /**
     * @param array<mixed> $definition something with fields
     * @param array<mixed> $schemes label by code
     *
     * @return array<mixed>
     */
    private static function fill(array $definition, array $schemes): array
    {
        $fields = $definition['fields'] ?? null;
        if (!is_array($fields)) {
            return $definition;
        }
        foreach ($fields as $name => $field) {
            if (is_array($field) && 'color_scheme' === ($field['type'] ?? null)) {
                $field['options'] = $schemes;
                $fields[$name] = $field;
            }
        }
        $definition['fields'] = $fields;

        return $definition;
    }

    public function prepend(ContainerBuilder $container): void
    {
        $this->prependDoctrineMigrations($container);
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
