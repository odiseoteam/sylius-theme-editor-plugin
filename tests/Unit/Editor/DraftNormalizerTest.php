<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use PHPUnit\Framework\TestCase;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;
use Sylius\TwigHooks\Hookable\Merger\HookableMerger;
use Sylius\TwigHooks\Registry\HookablesRegistry;

final class DraftNormalizerTest extends TestCase
{
    private const HOOK = 'sylius_shop.homepage.index';

    private DraftNormalizer $normalizer;

    protected function setUp(): void
    {
        $registry = new HookablesRegistry([
            new HookableTemplate(self::HOOK, 'banner', 'banner.html.twig', priority: 300),
            new HookableComponent(self::HOOK, 'latest_deals', 'sylius_shop:product:list', ['limit' => 4], priority: 200),
        ], new HookableMerger());

        $catalog = new SectionCatalog(
            [],
            ['hero' => ['label' => 'Hero', 'template' => 'hero.html.twig', 'fields' => [
                'title' => ['label' => 'Title', 'type' => 'text'],
                'background' => ['label' => 'Background', 'type' => 'color'],
            ]]],
            [self::HOOK => ['latest_deals' => ['label' => 'Deals', 'fields' => [
                'title' => ['label' => 'Title', 'type' => 'text', 'target' => 'settings'],
                'limit' => ['label' => 'Limit', 'type' => 'number', 'target' => 'props', 'min' => 1, 'max' => 12],
            ]]]],
        );

        $this->normalizer = new DraftNormalizer($registry, $catalog);
    }

    public function testTheListOrderBecomesThePriority(): void
    {
        $rows = $this->normalizer->normalize(self::HOOK, ['sections' => [
            ['id' => 'latest_deals', 'type' => null, 'visible' => true, 'values' => []],
            ['id' => 'custom_promo', 'type' => 'hero', 'visible' => true, 'values' => ['title' => 'Promo']],
            ['id' => 'banner', 'type' => null, 'visible' => false, 'values' => []],
        ]]);

        self::assertSame(['latest_deals', 'custom_promo', 'banner'], array_column($rows, 'name'));
        self::assertSame([30, 20, 10], array_column($rows, 'priority'));
        self::assertSame([false, false, true], array_column($rows, 'disabled'));
        self::assertSame(['title' => 'Promo'], $rows[1]['settings']);
    }

    public function testItSplitsCoreFieldsAndClampsNumbers(): void
    {
        $rows = $this->normalizer->normalize(self::HOOK, ['sections' => [
            ['id' => 'latest_deals', 'type' => null, 'values' => ['title' => '  Deals  ', 'limit' => '99', 'unknown' => 'x']],
        ]]);

        self::assertSame(['title' => 'Deals'], $rows[0]['settings']);
        self::assertSame(['limit' => 12], $rows[0]['props']);
    }

    public function testItDropsUnknownSectionsAndInvalidValues(): void
    {
        $rows = $this->normalizer->normalize(self::HOOK, ['sections' => [
            ['id' => 'not_in_code', 'type' => null],
            ['id' => '../evil', 'type' => 'hero'],
            ['id' => 'custom_a', 'type' => 'not_registered'],
            ['id' => 'banner', 'type' => 'hero'],
            ['id' => 'custom_b', 'type' => 'hero', 'values' => ['background' => 'red;position:fixed', 'title' => '']],
            ['id' => 'custom_b', 'type' => 'hero'],
        ]]);

        self::assertSame(['custom_b'], array_column($rows, 'name'));
        self::assertSame([], $rows[0]['settings']);
    }
}
