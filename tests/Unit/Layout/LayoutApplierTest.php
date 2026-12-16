<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use PHPUnit\Framework\TestCase;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class LayoutApplierTest extends TestCase
{
    private const HOOK = CatalogFactory::HOME;

    private LayoutApplier $applier;

    protected function setUp(): void
    {
        $this->applier = new LayoutApplier(CatalogFactory::create());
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
        self::assertSame('hero.html.twig', $result[1]->template);
        self::assertSame(['title' => 'Promo', 'blocks' => []], $result[1]->configuration);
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

    public function testItRendersEnabledBlocksAndMarksThemOnlyInPreview(): void
    {
        $override = new SectionOverride(self::HOOK, 'promo', type: 'hero', blocks: [
            new Block('a', 'heading', settings: ['text' => 'Hello']),
            new Block('b', 'heading', disabled: true),
            new Block('c', 'not_a_block'),
        ]);

        $live = $this->applier->create(self::HOOK, $override);
        $preview = $this->applier->create(self::HOOK, $override, true);

        self::assertNotNull($live);
        self::assertNotNull($preview);
        self::assertSame([['id' => 'a', 'type' => 'heading', 'template' => 'heading.html.twig', 'settings' => ['text' => 'Hello'], 'bindings' => [], 'blocks' => [], 'open' => '', 'close' => '']], $live->configuration['blocks']);
        /** @var list<array{open: string}> $blocks */
        $blocks = $preview->configuration['blocks'];
        self::assertSame('<!--te-node:sylius_shop.homepage.index|promo|a-->', $blocks[0]['open']);
    }

    public function testContainerBlocksRenderTheChildrenTheyAccept(): void
    {
        $override = new SectionOverride(self::HOOK, 'promo', type: 'hero', blocks: [
            new Block('g', 'group', children: [
                new Block('h', 'heading'),
                new Block('i', 'item'),
                new Block('acc', 'accordion', children: [new Block('i2', 'item'), new Block('h2', 'heading')]),
                new Block('hidden', 'group', disabled: true, children: [new Block('h3', 'heading')]),
            ]),
            new Block('orphan', 'item'),
        ]);

        $section = $this->applier->create(self::HOOK, $override, true);

        self::assertNotNull($section);
        /** @var list<array{id: string, open: string, blocks: list<array{id: string, open: string, blocks: list<array{id: string}>}>}> $blocks */
        $blocks = $section->configuration['blocks'];
        self::assertSame(['g'], array_column($blocks, 'id'));
        self::assertSame(['h', 'acc'], array_column($blocks[0]['blocks'], 'id'));
        self::assertSame(['i2'], array_column($blocks[0]['blocks'][1]['blocks'], 'id'));
        // Nested blocks are keyed by their section, whatever their depth.
        self::assertSame('<!--te-node:sylius_shop.homepage.index|promo|acc-->', $blocks[0]['blocks'][1]['open']);
    }

    public function testItBuildsAComponentForComponentSectionTypes(): void
    {
        $section = $this->applier->create(self::HOOK, new SectionOverride(self::HOOK, 'grid', type: 'products', props: ['limit' => 6]));

        self::assertInstanceOf(HookableComponent::class, $section);
        self::assertSame('sylius_shop:product:list', $section->component);
        self::assertSame(['template' => 'list.html.twig', 'limit' => 6], $section->props);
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
