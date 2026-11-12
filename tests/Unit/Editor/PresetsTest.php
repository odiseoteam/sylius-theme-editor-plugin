<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

final class PresetsTest extends TestCase
{
    private Presets $presets;

    protected function setUp(): void
    {
        $translator = new class() implements TranslatorInterface {
            use TranslatorTrait {
                trans as private identity;
            }

            /** @param array<string, mixed> $parameters */
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return ['app.heading' => 'Hello', 'app.preset' => 'Welcome'][$id] ?? $this->identity($id, $parameters, $domain, $locale);
            }
        };

        $catalog = new SectionCatalog(
            [],
            [],
            ['heading' => ['label' => 'Heading', 'icon' => 'tabler:heading', 'template' => 'heading.html.twig', 'fields' => [
                'text' => ['label' => 'Text', 'type' => 'text', 'default' => 'app.heading'],
                'size' => ['label' => 'Size', 'type' => 'select', 'default' => 'app.heading', 'options' => ['app.heading' => 'Big']],
            ]]],
            ['hero' => [
                'label' => 'Hero', 'category' => 'Banners', 'icon' => 'tabler:photo', 'template' => 'hero.html.twig', 'component' => null, 'props' => [],
                'root' => true, 'nested' => false, 'fields' => [], 'blocks' => ['heading'],
                'preset_blocks' => [
                    ['type' => 'heading', 'values' => ['text' => 'app.preset', 'size' => 'app.heading', 'unknown' => 'x']],
                    ['type' => 'not_a_block'],
                ],
            ]],
            [],
            [],
        );

        $this->presets = new Presets($catalog, $translator);
    }

    public function testItTranslatesTextDefaultsOnly(): void
    {
        $fields = [
            'title' => ['label' => 'Title', 'type' => 'text', 'default' => 'app.heading'],
            'style' => ['label' => 'Style', 'type' => 'segmented', 'default' => 'app.heading'],
            'limit' => ['label' => 'Limit', 'type' => 'range', 'default' => 4],
            'plain' => ['label' => 'Plain', 'type' => 'textarea', 'default' => 'Not a key'],
            'empty' => ['label' => 'Empty', 'type' => 'text'],
        ];

        self::assertSame(['title' => 'Hello', 'style' => 'app.heading', 'limit' => 4, 'plain' => 'Not a key'], $this->presets->defaults($fields));
    }

    public function testPresetBlocksKeepKnownFieldsAndTranslateTheirText(): void
    {
        self::assertSame([['type' => 'heading', 'values' => ['text' => 'Welcome', 'size' => 'app.heading']]], $this->presets->blocks('hero'));
        self::assertSame([], $this->presets->blocks('unknown'));
    }
}
