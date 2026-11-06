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
        /** @var array{pages: array<string, mixed>, section_types: array<string, array{template: string}>, core_sections: array<string, mixed>} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('odiseo_theme_editor.pages', $config['pages']);
        $container->setParameter('odiseo_theme_editor.section_types', $config['section_types']);
        $container->setParameter('odiseo_theme_editor.core_sections', $config['core_sections']);
        $container->setParameter(
            'odiseo_theme_editor.section_templates',
            array_map(static fn (array $type): string => $type['template'], $config['section_types']),
        );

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
