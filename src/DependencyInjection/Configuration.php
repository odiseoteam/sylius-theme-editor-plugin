<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('odiseo_sylius_theme_editor');

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('pages')
                    ->info('Shop pages the editor can change, each one rendered by a single hook.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('hook')->isRequired()->end()
                            ->scalarNode('route')->isRequired()->end()
                            ->enumNode('resource')->values([null, 'product'])->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('section_types')
                    ->info('Sections the merchant can add.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('template')->isRequired()->end()
                            ->variableNode('fields')->defaultValue([])->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('core_sections')
                    ->info('Labels and editable fields of the hookables Sylius ships, by hook.')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('hook')
                    ->arrayPrototype()
                        ->useAttributeAsKey('name')
                        ->arrayPrototype()
                            ->children()
                                ->scalarNode('label')->isRequired()->end()
                                ->variableNode('fields')->defaultValue([])->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
