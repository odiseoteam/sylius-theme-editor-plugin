<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use PHPUnit\Framework\TestCase;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;

final class LayoutApplierTest extends TestCase
{
    private const HOOK = 'sylius_shop.homepage.index';

    private LayoutApplier $applier;

    protected function setUp(): void
    {
        $this->applier = new LayoutApplier(['hero' => '@Plugin/hero.html.twig']);
    }

    public function testItKeepsTheCodeOrderWithoutOverrides(): void
    {
        $result = $this->applier->apply($this->homepage(), [self::HOOK], []);

        self::assertSame(['banner', 'latest_deals', 'new_collection', 'latest_products'], $this->names($result));
    }

    public function testItReordersHidesAndAddsSections(): void
    {
        $result = $this->applier->apply($this->homepage(), [self::HOOK], [self::HOOK => [
            'latest_products' => new SectionOverride(self::HOOK, 'latest_products', priority: 400),
            'new_collection' => new SectionOverride(self::HOOK, 'new_collection', disabled: true),
            'promo' => new SectionOverride(self::HOOK, 'promo', type: 'hero', priority: 350, settings: ['title' => 'Promo']),
        ]]);

        self::assertSame(['latest_products', 'promo', 'banner', 'latest_deals'], $this->names($result));
        self::assertInstanceOf(HookableTemplate::class, $result[1]);
        self::assertSame('@Plugin/hero.html.twig', $result[1]->template);
        self::assertSame(['title' => 'Promo'], $result[1]->configuration);
    }

    public function testItMergesSettingsAndPropsIntoACoreComponent(): void
    {
        $result = $this->applier->apply($this->homepage(), [self::HOOK], [self::HOOK => [
            'latest_deals' => new SectionOverride(self::HOOK, 'latest_deals', settings: ['title' => 'Deals'], props: ['limit' => 2]),
        ]]);

        $deals = $result[1];
        self::assertInstanceOf(HookableComponent::class, $deals);
        self::assertSame(['title' => 'Deals', 'test_attribute' => 'latest-deals'], $deals->configuration);
        self::assertSame(['limit' => 2, 'template' => 'list.html.twig'], $deals->props);
        self::assertSame(200, $deals->priority());
    }

    public function testItIgnoresUnknownSectionTypes(): void
    {
        $result = $this->applier->apply($this->homepage(), [self::HOOK], [self::HOOK => [
            'evil' => new SectionOverride(self::HOOK, 'evil', type: 'not_registered'),
        ]]);

        self::assertNotContains('evil', $this->names($result));
    }

    /** @return list<AbstractHookable> */
    private function homepage(): array
    {
        return [
            new HookableTemplate(self::HOOK, 'banner', 'banner.html.twig', priority: 300),
            new HookableComponent(self::HOOK, 'latest_deals', 'sylius_shop:product:list', ['limit' => 4, 'template' => 'list.html.twig'], configuration: ['title' => 'sylius.homepage.latest_deals', 'test_attribute' => 'latest-deals'], priority: 200),
            new HookableTemplate(self::HOOK, 'new_collection', 'new_collection.html.twig', priority: 100),
            new HookableComponent(self::HOOK, 'latest_products', 'sylius_shop:product:list', ['limit' => 8], priority: 0),
        ];
    }

    /**
     * @param list<AbstractHookable> $hookables
     *
     * @return list<string>
     */
    private function names(array $hookables): array
    {
        return array_map(static fn (AbstractHookable $hookable): string => $hookable->name, $hookables);
    }
}
