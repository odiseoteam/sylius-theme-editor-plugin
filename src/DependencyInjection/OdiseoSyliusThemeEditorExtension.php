<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class OdiseoSyliusThemeEditorExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array<string, array<string, mixed>> $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        foreach (['groups', 'pages', 'block_types', 'section_types', 'core_sections', 'theme_settings'] as $key) {
            $container->setParameter('odiseo_theme_editor.' . $key, $config[$key] ?? []);
        }

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');
    }

    public function prepend(ContainerBuilder $container): void
    {
        // POC: the editor scripts are inlined with source(); the plugin would build them with Encore.
        $container->prependExtensionConfig('twig', [
            'paths' => [\dirname(__DIR__, 2) . '/assets' => 'OdiseoSyliusThemeEditorAssets'],
        ]);
    }
}
