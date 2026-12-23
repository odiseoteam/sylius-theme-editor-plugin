<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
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
        $this->applier = new LayoutApplier();
    }

    public function testItKeepsTheCodeOrderWithoutOverrides(): void
    {
        $result = $this->apply(null);

        self::assertSame(['banner', 'latest_deals', 'new_collection', 'latest_products'], $this->names($result));
    }

    public function testItReordersHidesAndAddsSections(): void
    {
        $result = $this->apply(new ZoneLayout(['latest_products', 'promo', 'banner', 'latest_deals', 'new_collection'], [
            'new_collection' => new SectionOverride('new_collection', disabled: true),
            'promo' => new SectionOverride('promo', type: 'hero', settings: ['title' => 'Promo']),
        ]));

        self::assertSame(['latest_products', 'promo', 'banner', 'latest_deals'], $this->names($result));
        self::assertInstanceOf(HookableTemplate::class, $result[1]);
        self::assertSame('hero.html.twig', $result[1]->template);
        self::assertSame(['title' => 'Promo', 'blocks' => []], $result[1]->configuration);
    }

    public function testItMergesSettingsAndPropsIntoACoreComponent(): void
    {
        $result = $this->apply(new ZoneLayout(sections: [
            'latest_deals' => new SectionOverride('latest_deals', settings: ['title' => 'Deals'], props: ['limit' => 2]),
        ]));

        $deals = $result[1];
        self::assertInstanceOf(HookableComponent::class, $deals);
        self::assertSame(['title' => 'Deals', 'test_attribute' => 'latest-deals'], $deals->configuration);
        self::assertSame(['limit' => 2, 'template' => 'list.html.twig'], $deals->props);
        self::assertSame(200, $deals->priority());
    }

    public function testWhatTheMerchantDidNotChangeStaysAsInCode(): void
    {
        // Twig Hooks 0.9 has no conditions.
        $condition = property_exists(AbstractHookable::class, 'condition') ? ['condition' => 'context.product.enabled'] : [];
        $code = [
            new HookableTemplate(self::HOOK, 'banner', 'banner.html.twig', ['a' => 1], [], 300, ...$condition),
            new HookableComponent(self::HOOK, 'latest_deals', 'sylius_shop:product:list', ['limit' => 8], ['a' => 1], [], 200, ...$condition),
        ];

        $result = $this->apply(new ZoneLayout(sections: [
            'banner' => new SectionOverride('banner', settings: ['title' => 'New']),
            'latest_deals' => new SectionOverride('latest_deals', settings: ['title' => 'New']),
        ]), $code);

        self::assertSame(array_replace($code[0]->toArray(), ['configuration' => ['title' => 'New']]), $result[0]->toArray());
        self::assertSame(array_replace($code[1]->toArray(), ['configuration' => ['title' => 'New']]), $result[1]->toArray());
    }

    public function testACoreSectionCarriesItsScheme(): void
    {
        $result = $this->apply(new ZoneLayout(sections: [
            'latest_deals' => new SectionOverride('latest_deals', settings: ['scheme' => 'dark']),
            'banner' => new SectionOverride('banner', settings: ['scheme' => 'dark']),
        ]));

        self::assertSame('dark', $result[1]->configuration[LayoutApplier::WRAP_KEY] ?? null);
        // The banner declares no such field: its template may use "scheme" for something else.
        self::assertArrayNotHasKey(LayoutApplier::WRAP_KEY, $result[0]->configuration);
    }

    public function testASectionRenderedByAComponentCarriesItsScheme(): void
    {
        $result = $this->apply(new ZoneLayout(['products', 'hero'], [
            'products' => new SectionOverride('products', type: 'products', settings: ['scheme' => 'dark']),
            'hero' => new SectionOverride('hero', type: 'hero', settings: ['scheme' => 'dark']),
        ]));

        $products = $this->byName($result, 'products');
        $hero = $this->byName($result, 'hero');
        self::assertSame('dark', $products->configuration[LayoutApplier::WRAP_KEY] ?? null);
        // Its own template puts the class.
        self::assertArrayNotHasKey(LayoutApplier::WRAP_KEY, $hero->configuration);
        self::assertSame('dark', $hero->configuration['scheme']);
    }

    public function testAnUnknownSectionTypeIsSkipped(): void
    {
        // The plugin that declared it was uninstalled.
        $result = $this->apply(new ZoneLayout(['gone', 'banner'], ['gone' => new SectionOverride('gone', type: 'not_registered')]));

        self::assertSame(['banner', 'latest_deals', 'new_collection', 'latest_products'], $this->names($result));
    }

    public function testALaterInstalledSectionDoesNotJumpToTheTop(): void
    {
        // Stored before the plugin that adds "reviews", between the last two, was installed.
        $hookables = [...$this->homepage(), new HookableTemplate(self::HOOK, 'reviews', 'reviews.html.twig', priority: 50)];
        usort($hookables, static fn (AbstractHookable $a, AbstractHookable $b): int => $b->priority() <=> $a->priority());

        $result = $this->apply(new ZoneLayout(['latest_deals', 'banner', 'new_collection', 'latest_products']), $hookables);

        self::assertSame(['latest_deals', 'banner', 'new_collection', 'reviews', 'latest_products'], $this->names($result));
    }

    public function testWhenHooksAreMergedTheFirstOneWithAnOrderDecides(): void
    {
        $zones = ['second' => new ZoneLayout(['b', 'a'])];
        $hookables = [new HookableTemplate('second', 'a', 'a.html.twig'), new HookableTemplate('second', 'b', 'b.html.twig')];

        $result = $this->applier->apply($hookables, ['first', 'second'], static fn (string $zone): ?ZoneLayout => $zones[$zone] ?? null, CatalogFactory::create());

        self::assertSame(['b', 'a'], $this->names($result));
    }

    public function testItRendersEnabledBlocksAndMarksThemOnlyInPreview(): void
    {
        $override = new SectionOverride('promo', type: 'hero', blocks: [
            new Block('a', 'heading', settings: ['text' => 'Hello']),
            new Block('b', 'heading', disabled: true),
            new Block('c', 'not_a_block'),
        ]);

        $live = $this->applier->create(self::HOOK, $override, CatalogFactory::create());
        $preview = $this->applier->create(self::HOOK, $override, CatalogFactory::create(), true);

        self::assertNotNull($live);
        self::assertNotNull($preview);
        self::assertSame([['id' => 'a', 'type' => 'heading', 'template' => 'heading.html.twig', 'settings' => ['text' => 'Hello'], 'bindings' => [], 'blocks' => [], 'open' => '', 'close' => '']], $live->configuration['blocks']);
        /** @var list<array{open: string}> $blocks */
        $blocks = $preview->configuration['blocks'];
        self::assertSame('<!--te-node:sylius_shop.homepage.index|promo|a-->', $blocks[0]['open']);
    }

    public function testContainerBlocksRenderTheChildrenTheyAccept(): void
    {
        $override = new SectionOverride('promo', type: 'hero', blocks: [
            new Block('g', 'group', children: [
                new Block('h', 'heading'),
                new Block('i', 'item'),
                new Block('acc', 'accordion', children: [new Block('i2', 'item'), new Block('h2', 'heading')]),
                new Block('hidden', 'group', disabled: true, children: [new Block('h3', 'heading')]),
            ]),
            new Block('orphan', 'item'),
        ]);

        $section = $this->applier->create(self::HOOK, $override, CatalogFactory::create(), true);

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
        $section = $this->applier->create(self::HOOK, new SectionOverride('grid', type: 'products', props: ['limit' => 6]), CatalogFactory::create());

        self::assertInstanceOf(HookableComponent::class, $section);
        self::assertSame('sylius_shop:product:list', $section->component);
        self::assertSame(['template' => 'list.html.twig', 'limit' => 6], $section->props);
    }

    public function testEachLanguageGetsItsOwnTexts(): void
    {
        $layout = new ZoneLayout(sections: ['latest_deals' => new SectionOverride('latest_deals', settings: ['title' => 'Deals'], translations: ['es_ES' => ['title' => 'Ofertas']])]);

        self::assertSame('Ofertas', $this->titleOfDeals($layout, 'es_ES'));
        self::assertSame('Deals', $this->titleOfDeals($layout, 'fr_FR'));
        self::assertSame('Deals', $this->titleOfDeals($layout, null));
    }

    public function testALanguageCanHaveATextOfItsOwnOverTheOneInCode(): void
    {
        $layout = new ZoneLayout(sections: ['latest_deals' => new SectionOverride('latest_deals', translations: ['es_ES' => ['title' => 'Ofertas']])]);

        self::assertSame('Ofertas', $this->titleOfDeals($layout, 'es_ES'));
        self::assertSame('sylius.homepage.latest_deals', $this->titleOfDeals($layout, 'en_US'));
    }

    public function testTheTextsOfALanguageWinWhicheverTheDefaultOneIs(): void
    {
        $layout = new ZoneLayout(sections: ['latest_deals' => new SectionOverride('latest_deals', settings: ['title' => 'Common'], translations: ['en_US' => ['title' => 'Deals'], 'es_ES' => ['title' => 'Ofertas']])]);

        self::assertSame('Deals', $this->titleOfDeals($layout, 'en_US'));
        self::assertSame('Ofertas', $this->titleOfDeals($layout, 'es_ES'));
        self::assertSame('Common', $this->titleOfDeals($layout, 'fr_FR'));
    }

    public function testOnlyFieldsThatCanBeTranslatedAre(): void
    {
        $layout = new ZoneLayout(sections: ['latest_deals' => new SectionOverride('latest_deals', props: ['limit' => 2], translations: ['es_ES' => ['limit' => 9, 'gone' => 'x']])]);

        $deals = $this->byName($this->apply($layout, locale: 'es_ES'), 'latest_deals');

        self::assertInstanceOf(HookableComponent::class, $deals);
        self::assertSame(2, $deals->props['limit']);
        self::assertArrayNotHasKey('gone', $deals->configuration);
        self::assertArrayNotHasKey('gone', $deals->props);
    }

    public function testATextThatIsAPropIsTranslatedAsOne(): void
    {
        $override = new SectionOverride('grid', type: 'products', props: ['heading' => 'New'], translations: ['es_ES' => ['heading' => 'Nuevo']]);

        $section = $this->applier->create(self::HOOK, $override, CatalogFactory::create(), locale: 'es_ES');

        self::assertInstanceOf(HookableComponent::class, $section);
        self::assertSame('Nuevo', $section->props['heading']);
        self::assertArrayNotHasKey('heading', $section->configuration);
    }

    public function testTheBlocksOfAnAddedSectionAreTranslatedHoweverDeep(): void
    {
        $override = new SectionOverride('promo', type: 'hero', settings: ['title' => 'Sale'], translations: ['es_ES' => ['title' => 'Oferta']], blocks: [
            new Block('g', 'group', children: [
                new Block('h', 'heading', settings: ['text' => 'Hello'], translations: ['es_ES' => ['text' => 'Hola']]),
                new Block('h2', 'heading', settings: ['text' => 'Hello']),
            ]),
        ]);

        $section = $this->applier->create(self::HOOK, $override, CatalogFactory::create(), locale: 'es_ES');

        self::assertNotNull($section);
        self::assertSame('Oferta', $section->configuration['title']);
        /** @var list<array{blocks: list<array{settings: array<string, mixed>}>}> $blocks */
        $blocks = $section->configuration['blocks'];
        self::assertSame([['text' => 'Hola'], ['text' => 'Hello']], array_column($blocks[0]['blocks'], 'settings'));
    }

    private function titleOfDeals(ZoneLayout $layout, ?string $locale): mixed
    {
        return $this->byName($this->apply($layout, locale: $locale), 'latest_deals')->configuration['title'];
    }

    /**
     * @param list<AbstractHookable>|null $hookables
     *
     * @return list<AbstractHookable>
     */
    private function apply(?ZoneLayout $layout, ?array $hookables = null, ?string $locale = null): array
    {
        return $this->applier->apply(
            $hookables ?? $this->homepage(),
            [self::HOOK],
            static fn (string $zone): ?ZoneLayout => self::HOOK === $zone ? $layout : null,
            CatalogFactory::create(),
            locale: $locale,
        );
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

    /** @param list<AbstractHookable> $hookables */
    private function byName(array $hookables, string $name): AbstractHookable
    {
        foreach ($hookables as $hookable) {
            if ($name === $hookable->name) {
                return $hookable;
            }
        }

        self::fail('There is no ' . $name);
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
