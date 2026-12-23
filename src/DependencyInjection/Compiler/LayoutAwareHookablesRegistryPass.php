<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection\Compiler;

use Odiseo\SyliusThemeEditorPlugin\Hook\LayoutAwareHookablesRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * HookRenderer type-hints the concrete HookablesRegistry, so the registry is swapped for a subclass
 * instead of being decorated.
 */
final class LayoutAwareHookablesRegistryPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('sylius_twig_hooks.registry.hookables')) {
            return;
        }

        $container->getDefinition('sylius_twig_hooks.registry.hookables')
            ->setClass(LayoutAwareHookablesRegistry::class)
            ->addMethodCall('setLayout', [
                new Reference('odiseo_theme_editor.layout.provider'),
                new Reference('odiseo_theme_editor.layout.applier'),
                new Reference('odiseo_theme_editor.layout.preview_context'),
                new Reference('odiseo_theme_editor.catalog.provider'),
                new Reference('sylius.context.locale'),
            ])
        ;
    }
}
