<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\CodeLayout;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\DbalLayoutProvider;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use PHPUnit\Framework\TestCase;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;
use Sylius\TwigHooks\Hookable\Merger\HookableMerger;
use Sylius\TwigHooks\Registry\HookablesRegistry;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class DraftNormalizerTest extends TestCase
{
    private const HOOK = CatalogFactory::HOME;

    private const BANNER_HOOK = CatalogFactory::HOME . '.banner';

    private const DEALS_HOOK = CatalogFactory::HOME . '.latest_deals';

    private DraftNormalizer $normalizer;

    protected function setUp(): void
    {
        $registry = new HookablesRegistry([
            new HookableTemplate(self::HOOK, 'banner', 'banner.html.twig', priority: 300),
            new HookableComponent(self::HOOK, 'latest_deals', 'sylius_shop:product:list', ['limit' => 4], priority: 200),
            new HookableTemplate(self::BANNER_HOOK, 'image', 'image.html.twig'),
            new HookableTemplate(self::DEALS_HOOK, 'title', 'title.html.twig'),
            new HookableTemplate(CatalogFactory::HEADER, 'logo', 'logo.html.twig'),
            new HookableTemplate(CatalogFactory::PRODUCT, 'info', 'info.html.twig'),
        ], new HookableMerger());

        $this->normalizer = new DraftNormalizer(new CodeLayout($registry), CatalogFactory::create(), new FieldCleaner(new RichTextSanitizer()));
    }

    public function testTheListOrderBecomesThePriority(): void
    {
        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [
            ['id' => 'latest_deals', 'type' => null, 'visible' => true, 'values' => []],
            ['id' => 'custom_promo', 'type' => 'hero', 'visible' => true, 'values' => ['title' => 'Promo']],
            ['id' => 'banner', 'type' => null, 'visible' => false, 'values' => []],
        ]]])[self::HOOK];

        self::assertSame(['latest_deals', 'custom_promo', 'banner'], array_column($rows, 'name'));
        self::assertSame([30, 20, 10], array_column($rows, 'priority'));
        self::assertSame([false, false, true], array_column($rows, 'disabled'));
        self::assertSame(['title' => 'Promo'], $rows[1]['settings']);
    }

    public function testItSplitsCoreFieldsAndClampsNumbers(): void
    {
        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [
            ['id' => 'latest_deals', 'type' => null, 'values' => ['title' => '  Deals  ', 'limit' => '99', 'unknown' => 'x']],
        ]]])[self::HOOK];

        self::assertSame(['title' => 'Deals'], $rows[0]['settings']);
        self::assertSame(['limit' => 12], $rows[0]['props']);
    }

    public function testItDropsUnknownSectionsAndInvalidValues(): void
    {
        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [
            ['id' => 'not_in_code', 'type' => null],
            ['id' => '../evil', 'type' => 'hero'],
            ['id' => 'custom_a', 'type' => 'not_registered'],
            ['id' => 'custom_note', 'type' => 'note'],
            ['id' => 'banner', 'type' => 'hero'],
            ['id' => 'custom_b', 'type' => 'hero', 'values' => ['background' => 'red;position:fixed', 'title' => '', 'height' => 'huge', 'full_width' => 'yes', 'link' => 'javascript:alert(1)']],
            ['id' => 'custom_b', 'type' => 'hero'],
        ]]])[self::HOOK];

        self::assertSame(['custom_b'], array_column($rows, 'name'));
        self::assertSame([], $rows[0]['settings']);
    }

    public function testItKeepsOnlyTheBlocksTheSectionAccepts(): void
    {
        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [
            ['id' => 'custom_b', 'type' => 'hero', 'blocks' => [
                ['id' => 'h1', 'type' => 'heading', 'visible' => false, 'values' => ['text' => 'Hi', 'other' => 'x']],
                ['id' => 'h1', 'type' => 'heading'],
                ['id' => 'x1', 'type' => 'unknown'],
            ]],
        ]]])[self::HOOK];

        self::assertSame([['id' => 'h1', 'type' => 'heading', 'disabled' => true, 'settings' => ['text' => 'Hi']]], $this->export($rows[0]['blocks']));
    }

    public function testBlocksNestInsideTheContainersThatAcceptThem(): void
    {
        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [
            ['id' => 'custom_b', 'type' => 'hero', 'label' => ' <b>Promo</b> ', 'blocks' => [
                ['id' => 'g1', 'type' => 'group', 'label' => 'Columns', 'blocks' => [
                    ['id' => 'h1', 'type' => 'heading'],
                    ['id' => 'i1', 'type' => 'item'],
                    ['id' => 'g1', 'type' => 'group'],
                    ['id' => 'a1', 'type' => 'accordion', 'blocks' => [['id' => 'i2', 'type' => 'item'], ['id' => 'h2', 'type' => 'heading']]],
                ]],
                ['id' => 'i3', 'type' => 'item'],
            ]],
        ]]])[self::HOOK];

        self::assertSame('Promo', $rows[0]['settings'][SectionOverride::LABEL_KEY]);
        self::assertSame([['id' => 'g1', 'type' => 'group', 'label' => 'Columns', 'blocks' => [
            ['id' => 'h1', 'type' => 'heading'],
            ['id' => 'a1', 'type' => 'accordion', 'blocks' => [['id' => 'i2', 'type' => 'item']]],
        ]]], $this->export($rows[0]['blocks']));
    }

    public function testBlocksStopNestingAtTheDepthLimit(): void
    {
        $blocks = [];
        for ($depth = 8; $depth >= 1; --$depth) {
            $blocks = [['id' => 'g' . $depth, 'type' => 'group', 'blocks' => $blocks]];
        }

        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [['id' => 'custom_b', 'type' => 'hero', 'blocks' => $blocks]]]])[self::HOOK];

        $depth = 0;
        for ($level = $rows[0]['blocks']; [] !== $level; $level = $level[0]->children) {
            ++$depth;
        }
        self::assertSame(4, $depth);
    }

    public function testRichTextAndLinksAreCleaned(): void
    {
        $rows = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => [
            ['id' => 'custom_b', 'type' => 'hero', 'blocks' => [
                ['id' => 't1', 'type' => 'text', 'values' => ['text' => '<p onclick="x()">Hi <script>alert(1)</script><b>there</b></p>', 'link' => 'product:T_SHIRT']],
                ['id' => 't2', 'type' => 'text', 'values' => ['text' => '<p> </p>', 'link' => 'javascript:alert(1)']],
            ]],
        ]]])[self::HOOK];

        self::assertSame(['text' => '<p>Hi <strong>there</strong></p>', 'link' => 'product:T_SHIRT'], $rows[0]['blocks'][0]->settings);
        self::assertSame([], $rows[0]['blocks'][1]->settings);
    }

    public function testOnlyTheTemplateOfAPageCanUseItsDynamicSources(): void
    {
        $block = ['id' => 'h1', 'type' => 'heading', 'bindings' => ['text' => 'product.name', 'missing' => 'product.name']];
        $section = [['id' => 'custom_b', 'type' => 'hero', 'blocks' => [$block, ['id' => 'h2', 'type' => 'heading', 'bindings' => ['text' => 'product.unknown']]]]];

        $product = $this->normalizer->normalize('product', ['hooks' => [CatalogFactory::PRODUCT => $section, CatalogFactory::HEADER => $section]]);
        $home = $this->normalizer->normalize('home', ['hooks' => [self::HOOK => $section]]);

        self::assertSame(['text' => 'product.name'], $product[CatalogFactory::PRODUCT][0]['blocks'][0]->bindings);
        self::assertSame([], $product[CatalogFactory::PRODUCT][0]['blocks'][1]->bindings);
        self::assertSame([], $product[CatalogFactory::HEADER][0]['blocks'][0]->bindings);
        self::assertSame([], $home[self::HOOK][0]['blocks'][0]->bindings);
    }

    public function testNestedHooksOnlyTakeSectionsWhereTheParentAcceptsThem(): void
    {
        $note = ['id' => 'custom_note', 'type' => 'note', 'values' => ['text' => 'Free shipping']];
        $result = $this->normalizer->normalize('home', ['hooks' => [
            self::BANNER_HOOK => [['id' => 'image', 'type' => null], $note],
            self::DEALS_HOOK => [['id' => 'title', 'type' => null], $note],
            'sylius_shop.checkout.complete' => [['id' => 'anything', 'type' => null]],
        ]]);

        self::assertSame(['image', 'custom_note'], array_column($result[self::BANNER_HOOK], 'name'));
        self::assertSame(['title'], array_column($result[self::DEALS_HOOK], 'name'));
        self::assertArrayNotHasKey('sylius_shop.checkout.complete', $result);
    }

    public function testThemeSettingsAreStoredAsOneRow(): void
    {
        $result = $this->normalizer->normalize('home', ['theme' => ['primary' => '#D6336C', 'unknown' => 'x']]);

        self::assertSame(['primary' => '#d6336c'], $result[DbalLayoutProvider::THEME_HOOK][0]['settings']);
    }

    /**
     * @param list<Block> $blocks
     *
     * @return list<array<string, mixed>>
     */
    private function export(array $blocks): array
    {
        return array_map(static fn (Block $block): array => $block->toArray(), $blocks);
    }
}
