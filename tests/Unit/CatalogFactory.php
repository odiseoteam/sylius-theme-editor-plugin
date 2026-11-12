<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;

final class CatalogFactory
{
    public const HOME = 'sylius_shop.homepage.index';

    public const HEADER = 'sylius_shop.base.header';

    public static function create(): SectionCatalog
    {
        return new SectionCatalog(
            ['header' => ['label' => 'Header', 'hook' => self::HEADER]],
            ['home' => ['label' => 'Home', 'icon' => 'tabler:home', 'hook' => self::HOME, 'route' => 'home', 'resource' => null]],
            ['heading' => ['label' => 'Heading', 'icon' => 'tabler:heading', 'template' => 'heading.html.twig', 'fields' => [
                'text' => ['label' => 'Text', 'type' => 'text'],
            ]]],
            [
                'hero' => [
                    'label' => 'Hero', 'category' => 'Banners', 'icon' => 'tabler:photo', 'template' => 'hero.html.twig', 'component' => null, 'props' => [],
                    'root' => true, 'nested' => false, 'blocks' => ['heading'], 'preset_blocks' => [],
                    'fields' => [
                        'title' => ['label' => 'Title', 'type' => 'text'],
                        'background' => ['label' => 'Background', 'type' => 'color'],
                        'height' => ['label' => 'Height', 'type' => 'segmented', 'options' => ['small' => 'Small', 'large' => 'Large']],
                        'full_width' => ['label' => 'Full width', 'type' => 'toggle'],
                        'link' => ['label' => 'Link', 'type' => 'url'],
                    ],
                ],
                'products' => [
                    'label' => 'Products', 'category' => 'Products', 'icon' => 'tabler:layout-grid', 'template' => null, 'component' => 'sylius_shop:product:list', 'props' => ['template' => 'list.html.twig'],
                    'root' => true, 'nested' => false, 'blocks' => [], 'preset_blocks' => [],
                    'fields' => ['limit' => ['label' => 'Limit', 'type' => 'range', 'target' => 'props', 'min' => 1, 'max' => 12]],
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
                    ]],
                    'banner' => ['label' => 'Banner', 'icon' => null, 'accepts_sections' => true, 'fields' => []],
                ],
            ],
            ['colors' => ['label' => 'Colors', 'fields' => ['primary' => ['label' => 'Primary', 'type' => 'color']]]],
        );
    }
}
