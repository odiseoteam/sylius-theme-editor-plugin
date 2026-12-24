<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

final class CatalogFactory
{
    public const HOME = 'sylius_shop.homepage.index';

    public const HEADER = 'sylius_shop.base.header';

    public const PRODUCT = 'sylius_shop.product.show.content';

    /** As the extension leaves it: with the schemes as options. */
    public const SCHEME_FIELD = ['label' => 'Colors', 'type' => 'color_scheme', 'options' => ['default' => 'Shop', 'dark' => 'Dark']];

    public static function create(): SectionCatalog
    {
        return new SectionCatalog(
            ['header' => ['label' => 'Header', 'hook' => self::HEADER]],
            [
                'home' => ['label' => 'Home', 'icon' => 'tabler:home', 'hook' => self::HOME, 'route' => 'home', 'resource' => null],
                'product' => ['label' => 'Product', 'icon' => 'tabler:tag', 'hook' => self::PRODUCT, 'route' => 'product', 'resource' => 'product'],
            ],
            [
                'heading' => self::blockType('heading.html.twig', ['text' => ['label' => 'Text', 'type' => 'text']]),
                'text' => self::blockType('text.html.twig', ['text' => ['label' => 'Text', 'type' => 'richtext'], 'link' => ['label' => 'Link', 'type' => 'link']]),
                'group' => self::blockType('group.html.twig', [], ['*']),
                'accordion' => self::blockType('accordion.html.twig', [], ['item']),
                'spacer' => self::blockType('spacer.html.twig', ['height' => ['label' => 'Height', 'type' => 'range', 'min' => 4, 'max' => 120]]),
                'item' => self::blockType('item.html.twig', ['title' => ['label' => 'Title', 'type' => 'text']], [], true),
            ],
            [
                'hero' => [
                    'label' => 'Hero', 'category' => 'Banners', 'icon' => 'tabler:photo', 'template' => 'hero.html.twig', 'component' => null, 'props' => [],
                    'root' => true, 'nested' => false, 'blocks' => ['*'], 'preset_blocks' => [],
                    'fields' => [
                        'title' => ['label' => 'Title', 'type' => 'text'],
                        'background' => ['label' => 'Background', 'type' => 'color'],
                        'scheme' => self::SCHEME_FIELD,
                        'height' => ['label' => 'Height', 'type' => 'segmented', 'options' => ['small' => 'Small', 'large' => 'Large']],
                        'full_width' => ['label' => 'Full width', 'type' => 'toggle'],
                        'link' => ['label' => 'Link', 'type' => 'url'],
                    ],
                ],
                'products' => [
                    'label' => 'Products', 'category' => 'Products', 'icon' => 'tabler:layout-grid', 'template' => null, 'component' => 'sylius_shop:product:list', 'props' => ['template' => 'list.html.twig'],
                    'root' => true, 'nested' => false, 'blocks' => [], 'preset_blocks' => [],
                    'fields' => [
                        'heading' => ['label' => 'Heading', 'type' => 'text', 'target' => 'props'],
                        'limit' => ['label' => 'Limit', 'type' => 'range', 'target' => 'props', 'min' => 1, 'max' => 12],
                        'scheme' => self::SCHEME_FIELD,
                    ],
                ],
                'spacer' => [
                    'label' => 'Spacer', 'category' => 'Layout', 'icon' => 'tabler:separator-horizontal', 'template' => 'spacer.html.twig', 'component' => null, 'props' => [],
                    'root' => true, 'nested' => false, 'blocks' => [], 'preset_blocks' => [],
                    'fields' => ['height' => ['label' => 'Height', 'type' => 'range', 'min' => 8, 'max' => 160]],
                ],
                'note' => [
                    'label' => 'Note', 'category' => 'Text', 'icon' => 'tabler:align-left', 'template' => 'note.html.twig', 'component' => null, 'props' => [],
                    'root' => false, 'nested' => true, 'blocks' => [], 'preset_blocks' => [],
                    'fields' => ['text' => ['label' => 'Text', 'type' => 'textarea']],
                ],
            ],
            [
                self::HOME => [
                    'latest_deals' => ['label' => 'Deals', 'icon' => null, 'accepts_sections' => false, 'fields' => [
                        'title' => ['label' => 'Title', 'type' => 'text', 'target' => 'settings'],
                        'limit' => ['label' => 'Limit', 'type' => 'number', 'target' => 'props', 'min' => 1, 'max' => 12],
                        'scheme' => self::SCHEME_FIELD + ['target' => 'settings'],
                    ]],
                    'banner' => ['label' => 'Banner', 'icon' => null, 'accepts_sections' => true, 'fields' => []],
                ],
            ],
            ['product' => ['label' => 'Product', 'fields' => [
                'name' => ['label' => 'Name', 'type' => 'text', 'path' => 'name'],
                'description' => ['label' => 'Description', 'type' => 'richtext', 'path' => 'description'],
            ]]],
            ['page' => ['label' => 'Page', 'fields' => ['radius' => ['label' => 'Radius', 'type' => 'range', 'min' => 0, 'max' => 24]]]],
            [
                'default' => ['label' => 'Shop', 'colors' => ['background' => '#ffffff', 'text' => '#212529', 'primary' => '#22b99a']],
                'dark' => ['label' => 'Dark', 'colors' => ['background' => '#18212f', 'text' => '#f8fafc', 'primary' => '#5eead4']],
            ],
            [
                'theme' => ['label' => 'Shop', 'family' => null, 'weights' => null, 'files' => []],
                'serif' => ['label' => 'Serif', 'family' => "Georgia, 'Times New Roman', Times, serif", 'weights' => null, 'files' => []],
                'manrope' => ['label' => 'Manrope', 'family' => "'Manrope', system-ui, sans-serif", 'weights' => '200 800', 'files' => [
                    'latin' => 'bundles/odiseosyliusthemeeditorplugin/fonts/manrope/manrope-latin.woff2',
                    'latin-ext' => 'bundles/odiseosyliusthemeeditorplugin/fonts/manrope/manrope-latin-ext.woff2',
                ]],
                'lora' => ['label' => 'Lora', 'family' => "'Lora', Georgia, serif", 'weights' => '400 700', 'files' => [
                    'latin' => 'bundles/odiseosyliusthemeeditorplugin/fonts/lora/lora-latin.woff2',
                    'latin-ext' => 'bundles/odiseosyliusthemeeditorplugin/fonts/lora/lora-latin-ext.woff2',
                ]],
            ],
            [
                'night' => ['label' => 'Night', 'schemes' => [
                    'default' => ['background' => '#ffffff', 'text' => '#111111', 'primary' => '#0f766e'],
                    'dark' => ['background' => '#000000', 'text' => '#eeeeee', 'primary' => '#fbbf24'],
                ], 'settings' => ['radius' => 4]],
            ],
        );
    }

    public static function provider(): SectionCatalogProviderInterface
    {
        return new class(self::create()) implements SectionCatalogProviderInterface {
            public function __construct(private readonly SectionCatalog $catalog)
            {
            }

            public function forScope(LayoutScope $scope): SectionCatalog
            {
                return $this->catalog;
            }

            public function current(): SectionCatalog
            {
                return $this->catalog;
            }
        };
    }

    /**
     * @param array<string, array{label: string, type: string}> $fields
     * @param list<string> $blocks
     *
     * @return array{label: string, category: string, icon: string, template: string, fields: array<string, array{label: string, type: string}>, blocks: list<string>, child_only: bool, preset_blocks: array<mixed>}
     */
    private static function blockType(string $template, array $fields, array $blocks = [], bool $childOnly = false): array
    {
        return ['label' => 'Block', 'category' => 'Basic', 'icon' => 'tabler:square', 'template' => $template, 'fields' => $fields, 'blocks' => $blocks, 'child_only' => $childOnly, 'preset_blocks' => []];
    }
}
