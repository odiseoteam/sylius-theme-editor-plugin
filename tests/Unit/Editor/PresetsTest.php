<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

final class PresetsTest extends TestCase
{
    private Presets $presets;

    private SectionCatalog $catalog;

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

        $this->catalog = new SectionCatalog(
            [],
            [],
            [
                'heading' => ['label' => 'Heading', 'category' => 'Basic', 'icon' => 'tabler:heading', 'template' => 'heading.html.twig', 'blocks' => [], 'child_only' => false, 'preset_blocks' => [], 'fields' => [
                    'text' => ['label' => 'Text', 'type' => 'text', 'default' => 'app.heading'],
                    'size' => ['label' => 'Size', 'type' => 'select', 'default' => 'app.heading', 'options' => ['app.heading' => 'Big']],
                ]],
                'group' => ['label' => 'Group', 'category' => 'Layout', 'icon' => 'tabler:folder', 'template' => 'group.html.twig', 'blocks' => ['*'], 'child_only' => false, 'fields' => [], 'preset_blocks' => [
                    ['type' => 'heading'],
                ]],
            ],
            ['hero' => [
                'label' => 'Hero', 'category' => 'Banners', 'icon' => 'tabler:photo', 'template' => 'hero.html.twig', 'component' => null, 'props' => [],
                'root' => true, 'nested' => false, 'fields' => [], 'blocks' => ['*'],
                'preset_blocks' => [
                    ['type' => 'heading', 'values' => ['text' => 'app.preset', 'unknown' => 'x']],
                    ['type' => 'not_a_block'],
                    ['type' => 'group'],
                    ['type' => 'group', 'blocks' => []],
                ],
            ]],
            [],
            [],
            [],
        );

        $this->presets = new Presets($translator);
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

    public function testPresetBlocksStartFromTheDefaultsAndTranslateTheirText(): void
    {
        $blocks = $this->presets->sectionBlocks($this->catalog, 'hero');

        self::assertSame(['heading', 'group', 'group'], array_map(static fn (Block $block): string => $block->type, $blocks));
        self::assertSame(['text' => 'Welcome', 'size' => 'app.heading'], $blocks[0]->settings);
        self::assertSame([], $this->presets->sectionBlocks($this->catalog, 'unknown'));
    }

    public function testAContainerComesWithItsOwnPresetUnlessTheSectionSaysOtherwise(): void
    {
        $blocks = $this->presets->sectionBlocks($this->catalog, 'hero');

        self::assertSame(['text' => 'Hello', 'size' => 'app.heading'], $blocks[1]->children[0]->settings);
        self::assertSame([], $blocks[2]->children);
        self::assertCount(1, $this->presets->blockChildren($this->catalog, 'group'));
    }
}
