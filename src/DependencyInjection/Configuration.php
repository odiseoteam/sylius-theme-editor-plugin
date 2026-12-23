<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection;

use Odiseo\SyliusThemeEditorPlugin\Theme\FontFaceCss;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('odiseo_sylius_theme_editor');

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('mcp')
                    ->info('The tools for AI assistants, in the MCP server of sylius/admin-mcp-server-plugin when it is installed.')
                    ->canBeDisabled()
                ->end()
                ->arrayNode('groups')
                    ->info('Hooks shared by every page (header, footer), edited next to the page template.')
                    ->children()
                        ->arrayNode('header')
                            ->children()
                                ->scalarNode('label')->isRequired()->end()
                                ->scalarNode('hook')->isRequired()->end()
                            ->end()
                        ->end()
                        ->arrayNode('footer')
                            ->children()
                                ->scalarNode('label')->isRequired()->end()
                                ->scalarNode('hook')->isRequired()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('pages')
                    ->info('Shop pages the editor can change, each one rendered by a single hook.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('icon')->defaultValue('tabler:file')->end()
                            ->scalarNode('hook')->isRequired()->end()
                            ->scalarNode('route')->isRequired()->end()
                            ->enumNode('resource')->info('What the page shows: it picks the preview sample and the dynamic sources.')->values([null, 'product', 'taxon', 'page'])->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('block_types')
                    ->info('Blocks the merchant can add inside sections that accept them.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('category')->defaultValue('odiseo_theme_editor.category.basic')->end()
                            ->scalarNode('icon')->defaultValue('tabler:square')->end()
                            ->scalarNode('template')->isRequired()->end()
                            ->variableNode('fields')->defaultValue([])->end()
                            ->arrayNode('blocks')->info('Block types it can hold; "*" is every type that is not child_only.')->scalarPrototype()->end()->end()
                            ->booleanNode('child_only')->info('Only offered inside the blocks that list it.')->defaultFalse()->end()
                            ->variableNode('preset_blocks')->defaultValue([])->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('section_types')
                    ->info('Sections the merchant can add. "root" ones go into a page or group; "nested" ones inside a core section.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('category')->defaultValue('Other')->end()
                            ->scalarNode('icon')->defaultValue('tabler:section')->end()
                            ->scalarNode('template')->defaultNull()->end()
                            ->scalarNode('component')->defaultNull()->end()
                            ->variableNode('props')->defaultValue([])->end()
                            ->booleanNode('root')->defaultTrue()->end()
                            ->booleanNode('nested')->defaultFalse()->end()
                            ->variableNode('fields')->defaultValue([])->end()
                            ->arrayNode('blocks')->scalarPrototype()->end()->end()
                            ->variableNode('preset_blocks')->defaultValue([])->end()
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
                                ->scalarNode('icon')->defaultNull()->end()
                                ->booleanNode('accepts_sections')->info('Whether "nested" section types can be added among its children.')->defaultFalse()->end()
                                ->variableNode('fields')->defaultValue([])->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('sources')
                    ->info('Data a field can be connected to instead of fixed content, by the resource of the page.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->arrayNode('fields')
                                ->useAttributeAsKey('name')
                                ->arrayPrototype()
                                    ->children()
                                        ->scalarNode('label')->isRequired()->end()
                                        ->enumNode('type')->values(['text', 'richtext'])->defaultValue('text')->end()
                                        ->scalarNode('path')->isRequired()->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('color_schemes')
                    ->info('Sets of colors a section picks from. "default" is the page itself.')
                    ->useAttributeAsKey('code')
                    ->validate()
                        ->ifTrue(static fn (array $schemes): bool => [] !== array_filter(array_keys($schemes), static fn (int|string $code): bool => 1 !== preg_match('/^[a-z0-9_]+$/', (string) $code)))
                        ->thenInvalid('Color scheme codes are lowercase letters, digits and underscores.')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->arrayNode('colors')
                                ->isRequired()
                                ->children()
                                    ->scalarNode('background')->isRequired()->end()
                                    ->scalarNode('text')->isRequired()->end()
                                    ->scalarNode('primary')->isRequired()->end()
                                ->end()
                                ->validate()
                                    ->ifTrue(self::hasInvalidColor(...))
                                    ->thenInvalid('Scheme colors are written as #rrggbb.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('fonts')
                    ->info('Fonts the merchant picks from, for text and headings.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('family')
                                ->info('The CSS font-family. Null keeps the one of the shop.')
                                ->defaultNull()
                                ->validate()
                                    ->ifTrue(static fn (mixed $family): bool => null !== $family && (!is_string($family) || 1 !== preg_match('/^[A-Za-z0-9 ,\'"-]+$/', $family)))
                                    ->thenInvalid('A font family holds names, quotes, spaces, commas and hyphens only.')
                                ->end()
                            ->end()
                            ->scalarNode('weights')
                                ->defaultNull()
                                ->validate()
                                    ->ifTrue(static fn (mixed $weights): bool => null !== $weights && (!is_string($weights) || 1 !== preg_match('/^\d{1,4}( \d{1,4})?$/', $weights)))
                                    ->thenInvalid('Weights are one number or a range such as "100 900".')
                                ->end()
                            ->end()
                            ->arrayNode('files')
                                ->info('woff2 files by subset (latin, latin-ext), as asset paths or addresses.')
                                // Replaced and not merged, so an empty list takes the files out of a font.
                                ->performNoDeepMerging()
                                ->useAttributeAsKey('subset')
                                ->scalarPrototype()
                                    ->validate()
                                        ->ifTrue(static fn (mixed $file): bool => !is_string($file) || 1 !== preg_match('/^[^\'"()\s]+$/', $file))
                                        ->thenInvalid('A font file path has no quotes, parentheses or spaces.')
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->validate()
                            ->ifTrue(self::isUnnamedFont(...))
                            ->thenInvalid('A font with files starts its family with the quoted name of the font.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('theme_presets')
                    ->info('One-click styles: colors of the schemes, and theme settings.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->arrayNode('schemes')
                                ->useAttributeAsKey('scheme')
                                ->arrayPrototype()
                                    ->children()
                                        ->scalarNode('background')->end()
                                        ->scalarNode('text')->end()
                                        ->scalarNode('primary')->end()
                                    ->end()
                                    ->validate()
                                        // Null takes a color out of a style another file declares.
                                        ->ifTrue(static fn (array $colors): bool => self::hasInvalidColor(array_filter($colors, static fn (mixed $color): bool => null !== $color)))
                                        ->thenInvalid('Scheme colors are written as #rrggbb.')
                                    ->end()
                                ->end()
                            ->end()
                            ->variableNode('settings')->defaultValue([])->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('theme_settings')
                    ->info('Global settings, grouped as the editor shows them.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->variableNode('fields')->defaultValue([])->end()
                            ->booleanNode('styled')->info('Whether a one-click style sets these fields.')->defaultTrue()->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
            // On the root: the schemes and the styles can come from different files.
            ->validate()
                ->always(self::checkStyles(...))
            ->end()
        ;

        return $treeBuilder;
    }

    /** @param array{family: string|null, files: array<string, string>} $font */
    private static function isUnnamedFont(array $font): bool
    {
        return [] !== $font['files'] && null === FontFaceCss::name($font['family']);
    }

    /** @param array<mixed> $colors by role */
    private static function hasInvalidColor(array $colors): bool
    {
        return [] !== array_filter($colors, static fn (mixed $color): bool => !is_string($color) || 1 !== preg_match('/^#[0-9a-fA-F]{6}$/', $color));
    }

    /**
     * @param array{color_schemes: array<string, mixed>, theme_presets: array<string, array{schemes: array<string, mixed>}>} $config
     *
     * @return array<string, mixed>
     */
    private static function checkStyles(array $config): array
    {
        foreach ($config['theme_presets'] as $code => $style) {
            foreach (array_keys(array_diff_key($style['schemes'], $config['color_schemes'])) as $scheme) {
                throw new \InvalidArgumentException(sprintf('The style "%s" uses the color scheme "%s", which does not exist.', $code, $scheme));
            }
        }

        return $config;
    }
}
