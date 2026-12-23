<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\CodeLayout;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Odiseo\SyliusThemeEditorPlugin\Editor\UnavailableContent;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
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

        $this->normalizer = new DraftNormalizer(new CodeLayout($registry), new FieldCleaner(new RichTextSanitizer()), new UnavailableContent());
    }

    public function testSendingThePageAsItIsInCodeGivesAnEmptyDocument(): void
    {
        self::assertSame([], $this->home([
            ['id' => 'banner', 'type' => null, 'visible' => true, 'values' => [], 'label' => null],
            ['id' => 'latest_deals', 'type' => null, 'visible' => true, 'values' => [], 'label' => null],
        ]));
    }

    public function testHidingOneSectionStoresOnlyThatSection(): void
    {
        self::assertSame(['sections' => ['latest_deals' => ['disabled' => true]]], $this->home([
            ['id' => 'banner', 'type' => null],
            ['id' => 'latest_deals', 'type' => null, 'visible' => false],
        ]));
    }

    public function testMovingSectionsStoresOnlyTheOrder(): void
    {
        self::assertSame(['order' => ['latest_deals', 'banner']], $this->home([
            ['id' => 'latest_deals', 'type' => null],
            ['id' => 'banner', 'type' => null],
        ]));
    }

    public function testAnAddedSectionIsStoredWithItsPlace(): void
    {
        self::assertSame([
            'order' => ['banner', 'custom_promo', 'latest_deals'],
            'sections' => ['custom_promo' => ['type' => 'hero', 'settings' => ['title' => 'Promo']]],
        ], $this->home([
            ['id' => 'banner', 'type' => null],
            ['id' => 'custom_promo', 'type' => 'hero', 'values' => ['title' => 'Promo']],
            ['id' => 'latest_deals', 'type' => null],
        ]));
    }

    public function testItSplitsCoreFieldsAndClampsNumbers(): void
    {
        self::assertSame(['settings' => ['title' => 'Deals'], 'props' => ['limit' => 12]], $this->section($this->home([
            ['id' => 'latest_deals', 'type' => null, 'values' => ['title' => '  Deals  ', 'limit' => '99', 'unknown' => 'x']],
        ]), 'latest_deals'));
    }

    public function testItDropsUnknownSectionsAndInvalidValues(): void
    {
        $document = $this->home([
            ['id' => 'not_in_code', 'type' => null],
            ['id' => '../evil', 'type' => 'hero'],
            ['id' => 'custom_a', 'type' => 'not_registered'],
            ['id' => 'custom_note', 'type' => 'note'],
            ['id' => 'banner', 'type' => 'hero'],
            ['id' => 'custom_b', 'type' => 'hero', 'values' => ['background' => 'red;position:fixed', 'title' => '', 'height' => 'huge', 'full_width' => 'yes', 'link' => 'javascript:alert(1)']],
            ['id' => 'custom_b', 'type' => 'hero'],
        ]);

        self::assertSame(['order' => ['custom_b'], 'sections' => ['custom_b' => ['type' => 'hero']]], $document);
    }

    public function testItKeepsOnlyTheBlocksTheSectionAccepts(): void
    {
        self::assertSame([['id' => 'h1', 'type' => 'heading', 'disabled' => true, 'settings' => ['text' => 'Hi']]], $this->blocks([
            ['id' => 'h1', 'type' => 'heading', 'visible' => false, 'values' => ['text' => 'Hi', 'other' => 'x']],
            ['id' => 'h1', 'type' => 'heading'],
            ['id' => 'x1', 'type' => 'unknown'],
        ]));
    }

    public function testNamesAreKeptAsPlainText(): void
    {
        $document = $this->home([
            ['id' => 'banner', 'type' => null, 'label' => ' <b>Main</b> '],
            ['id' => 'latest_deals', 'type' => null, 'label' => '   '],
        ]);

        self::assertSame(['sections' => ['banner' => ['label' => 'Main']]], $document);
    }

    public function testBlocksNestInsideTheContainersThatAcceptThem(): void
    {
        self::assertSame([['id' => 'g1', 'type' => 'group', 'label' => 'Columns', 'blocks' => [
            ['id' => 'h1', 'type' => 'heading'],
            ['id' => 'a1', 'type' => 'accordion', 'blocks' => [['id' => 'i2', 'type' => 'item']]],
        ]]], $this->blocks([
            ['id' => 'g1', 'type' => 'group', 'label' => 'Columns', 'blocks' => [
                ['id' => 'h1', 'type' => 'heading'],
                ['id' => 'i1', 'type' => 'item'],
                ['id' => 'g1', 'type' => 'group'],
                ['id' => 'a1', 'type' => 'accordion', 'blocks' => [['id' => 'i2', 'type' => 'item'], ['id' => 'h2', 'type' => 'heading']]],
            ]],
            ['id' => 'i3', 'type' => 'item'],
        ]));
    }

    public function testBlocksStopNestingAtTheDepthLimit(): void
    {
        $blocks = [];
        for ($depth = 8; $depth >= 1; --$depth) {
            $blocks = [['id' => 'g' . $depth, 'type' => 'group', 'blocks' => $blocks]];
        }

        self::assertSame(4, substr_count((string) json_encode($this->blocks($blocks)), '"type":"group"'));
    }

    public function testRichTextAndLinksAreCleaned(): void
    {
        self::assertSame([
            ['id' => 't1', 'type' => 'text', 'settings' => ['text' => '<p>Hi <strong>there</strong></p>', 'link' => 'product:T_SHIRT']],
            ['id' => 't2', 'type' => 'text'],
        ], $this->blocks([
            ['id' => 't1', 'type' => 'text', 'values' => ['text' => '<p onclick="x()">Hi <script>alert(1)</script><b>there</b></p>', 'link' => 'product:T_SHIRT']],
            ['id' => 't2', 'type' => 'text', 'values' => ['text' => '<p> </p>', 'link' => 'javascript:alert(1)']],
        ]));
    }

    public function testOnlyTheTemplateOfAPageCanUseItsDynamicSources(): void
    {
        $sections = [['id' => 'custom_b', 'type' => 'hero', 'blocks' => [
            ['id' => 'h1', 'type' => 'heading', 'bindings' => ['text' => 'product.name', 'missing' => 'product.name']],
            ['id' => 'h2', 'type' => 'heading', 'bindings' => ['text' => 'product.unknown']],
        ]]];
        $plain = [['id' => 'h1', 'type' => 'heading'], ['id' => 'h2', 'type' => 'heading']];

        $product = $this->documents('product', [CatalogFactory::PRODUCT => $sections, CatalogFactory::HEADER => $sections]);
        $home = $this->documents('home', [self::HOOK => $sections]);

        self::assertSame(
            [['id' => 'h1', 'type' => 'heading', 'bindings' => ['text' => 'product.name']], ['id' => 'h2', 'type' => 'heading']],
            $this->section($product[CatalogFactory::PRODUCT], 'custom_b')['blocks'] ?? null,
        );
        self::assertSame($plain, $this->section($product[CatalogFactory::HEADER], 'custom_b')['blocks'] ?? null);
        self::assertSame($plain, $this->section($home[self::HOOK], 'custom_b')['blocks'] ?? null);
    }

    public function testNestedHooksOnlyTakeSectionsWhereTheParentAcceptsThem(): void
    {
        $note = ['id' => 'custom_note', 'type' => 'note', 'values' => ['text' => 'Free shipping']];

        $documents = $this->documents('home', [
            self::BANNER_HOOK => [['id' => 'image', 'type' => null], $note],
            self::DEALS_HOOK => [['id' => 'title', 'type' => null], $note],
            'sylius_shop.checkout.complete' => [['id' => 'anything', 'type' => null]],
        ]);

        self::assertSame(['image', 'custom_note'], $documents[self::BANNER_HOOK]['order'] ?? null);
        self::assertSame([], $documents[self::DEALS_HOOK]);
        self::assertArrayNotHasKey('sylius_shop.checkout.complete', $documents);
    }

    public function testOnlyWhatWasSentIsReturnedWithTheRevisionItCameFrom(): void
    {
        $draft = $this->normalizer->normalize(CatalogFactory::create(), 'home', [
            'zones' => [self::HOOK => ['revision' => 'abc', 'sections' => []], self::BANNER_HOOK => ['revision' => 7, 'sections' => []]],
        ], []);

        self::assertSame([self::HOOK, self::BANNER_HOOK], array_keys($draft->documents));
        self::assertSame([self::HOOK => 'abc', self::BANNER_HOOK => ''], $draft->revisions);
    }

    public function testThemeSettingsAreAZoneOfTheirOwn(): void
    {
        $draft = $this->normalizer->normalize(CatalogFactory::create(), 'home', ['theme' => ['revision' => 'abc', 'values' => ['primary' => '#D6336C', 'unknown' => 'x']]], []);

        self::assertSame([LayoutStorageInterface::THEME_ZONE => ['settings' => ['primary' => '#d6336c']]], $draft->documents);
        self::assertSame([LayoutStorageInterface::THEME_ZONE => 'abc'], $draft->revisions);
    }

    public function testWhatTheEditorCannotShowAnymoreStaysWhereItWas(): void
    {
        $map = ['id' => 'map', 'type' => 'map_of_an_absent_plugin', 'settings' => ['zoom' => 3]];
        $brands = ['type' => 'brands_of_an_absent_plugin', 'settings' => ['limit' => 6]];
        $stored = [
            'order' => ['banner', 'brands', 'promo', 'latest_deals'],
            'sections' => [
                'brands' => $brands,
                'promo' => ['type' => 'hero', 'settings' => ['title' => 'Old', 'absent_field' => 'x'], 'blocks' => [
                    ['id' => 'h1', 'type' => 'heading'],
                    $map,
                    ['id' => 'g1', 'type' => 'group', 'blocks' => [['id' => 'map2'] + $map]],
                ]],
                'absent_core' => ['disabled' => true],
            ],
        ];

        $document = $this->documents('home', [self::HOOK => [
            ['id' => 'latest_deals', 'type' => null],
            ['id' => 'banner', 'type' => null],
            ['id' => 'promo', 'type' => 'hero', 'values' => ['title' => 'New'], 'blocks' => [
                ['id' => 'g1', 'type' => 'group'],
                ['id' => 'h1', 'type' => 'heading'],
            ]],
        ]], [self::HOOK => $stored])[self::HOOK];

        self::assertSame(['latest_deals', 'banner', 'brands', 'promo'], $document['order'] ?? null);
        self::assertSame($brands, $this->section($document, 'brands'));
        self::assertSame(['disabled' => true], $this->section($document, 'absent_core'));
        self::assertSame(['type' => 'hero', 'settings' => ['absent_field' => 'x', 'title' => 'New'], 'blocks' => [
            ['id' => 'g1', 'type' => 'group', 'blocks' => [['id' => 'map2'] + $map]],
            ['id' => 'h1', 'type' => 'heading'],
            $map,
        ]], $this->section($document, 'promo'));
    }

    public function testWhatTheMerchantRemovedOrEmptiedDoesNotComeBack(): void
    {
        $stored = ['order' => ['banner', 'promo', 'latest_deals'], 'sections' => [
            'promo' => ['type' => 'hero', 'blocks' => [['id' => 'map', 'type' => 'absent']]],
            'latest_deals' => ['settings' => ['title' => 'Deals'], 'props' => ['limit' => 4]],
        ]];

        self::assertSame([self::HOOK => []], $this->documents('home', [self::HOOK => [
            ['id' => 'banner', 'type' => null],
            ['id' => 'latest_deals', 'type' => null],
        ]], [self::HOOK => $stored]));
    }

    public function testTheTextsOfEachLanguageAreStoredInSectionsAndBlocks(): void
    {
        $document = $this->home([
            ['id' => 'banner', 'type' => null],
            // Nothing else differs from the code.
            ['id' => 'latest_deals', 'type' => null, 'translations' => ['es_ES' => ['title' => ' Ofertas ', 'limit' => 9]]],
            ['id' => 'promo', 'type' => 'hero', 'translations' => ['es_ES' => ['title' => '']], 'blocks' => [
                ['id' => 'g', 'type' => 'group', 'blocks' => [
                    ['id' => 'h', 'type' => 'heading', 'values' => ['text' => 'Hello'], 'translations' => ['es_ES' => ['text' => 'Hola'], 'es_ES<' => ['text' => 'x']]],
                ]],
            ]],
        ]);

        self::assertSame(['translations' => ['es_ES' => ['title' => 'Ofertas']]], $this->section($document, 'latest_deals'));
        self::assertSame(['type' => 'hero', 'blocks' => [
            ['id' => 'g', 'type' => 'group', 'blocks' => [
                ['id' => 'h', 'type' => 'heading', 'settings' => ['text' => 'Hello'], 'translations' => ['es_ES' => ['text' => 'Hola']]],
            ]],
        ]], $this->section($document, 'promo'));
    }

    public function testTheTextsOfALanguageTheChannelNoLongerHasAreKept(): void
    {
        $stored = ['order' => ['banner', 'latest_deals', 'promo'], 'sections' => [
            'latest_deals' => ['translations' => ['es_ES' => ['title' => 'Ofertas'], 'fr_FR' => ['title' => 'Offres']]],
            'promo' => ['type' => 'hero', 'blocks' => [['id' => 'g', 'type' => 'group', 'blocks' => [
                ['id' => 'h', 'type' => 'heading', 'translations' => ['es_ES' => ['text' => 'Hola'], 'fr_FR' => ['text' => 'Salut']]],
            ]]]],
        ]];

        $document = $this->documents('home', [self::HOOK => [
            ['id' => 'banner', 'type' => null],
            ['id' => 'latest_deals', 'type' => null],
            ['id' => 'promo', 'type' => 'hero', 'blocks' => [['id' => 'g', 'type' => 'group', 'blocks' => [['id' => 'h', 'type' => 'heading']]]]],
        ]], [self::HOOK => $stored])[self::HOOK];

        // Spanish is a language of the channel: without texts, the merchant emptied them.
        self::assertSame(['translations' => ['fr_FR' => ['title' => 'Offres']]], $this->section($document, 'latest_deals'));
        self::assertSame(['type' => 'hero', 'blocks' => [['id' => 'g', 'type' => 'group', 'blocks' => [
            ['id' => 'h', 'type' => 'heading', 'translations' => ['fr_FR' => ['text' => 'Salut']]],
        ]]]], $this->section($document, 'promo'));
    }

    public function testABlockThatMovedKeepsTheTextsOfALanguageTheChannelNoLongerHas(): void
    {
        $stored = ['order' => ['banner', 'latest_deals', 'promo'], 'sections' => ['promo' => ['type' => 'hero', 'blocks' => [
            ['id' => 'before', 'type' => 'heading', 'translations' => ['fr_FR' => ['text' => 'Salut']]],
        ]]]];

        // Moving or duplicating a block gives it a new id; undoing a removal sends what is not stored anymore.
        $document = $this->documents('home', [self::HOOK => [
            ['id' => 'banner', 'type' => null],
            ['id' => 'latest_deals', 'type' => null],
            ['id' => 'promo', 'type' => 'hero', 'blocks' => [['id' => 'after', 'type' => 'heading', 'translations' => ['fr_FR' => ['text' => '<b>Salut</b>', 'size' => 9]]]]],
        ]], [self::HOOK => $stored])[self::HOOK];

        self::assertSame(['type' => 'hero', 'blocks' => [['id' => 'after', 'type' => 'heading', 'translations' => ['fr_FR' => ['text' => '<b>Salut</b>']]]]], $this->section($document, 'promo'));
    }

    public function testWhatWasSentOfALanguageTheChannelNoLongerHasWins(): void
    {
        $stored = ['sections' => ['latest_deals' => ['translations' => ['fr_FR' => ['title' => 'Vieux']]]]];

        $document = $this->documents('home', [self::HOOK => [
            ['id' => 'banner', 'type' => null],
            ['id' => 'latest_deals', 'type' => null, 'translations' => ['fr_FR' => ['title' => 'Nouveau']]],
        ]], [self::HOOK => $stored])[self::HOOK];

        self::assertSame(['translations' => ['fr_FR' => ['title' => 'Nouveau']]], $this->section($document, 'latest_deals'));
    }

    public function testTheTranslationOfAFieldNothingDefinesAnymoreIsKept(): void
    {
        $stored = ['sections' => ['latest_deals' => ['translations' => ['es_ES' => ['title' => 'Viejo', 'absent' => 'x']]]]];

        $document = $this->documents('home', [self::HOOK => [
            ['id' => 'banner', 'type' => null],
            ['id' => 'latest_deals', 'type' => null, 'translations' => ['es_ES' => ['title' => 'Nuevo']]],
        ]], [self::HOOK => $stored])[self::HOOK];

        self::assertSame(['translations' => ['es_ES' => ['absent' => 'x', 'title' => 'Nuevo']]], $this->section($document, 'latest_deals'));
    }

    public function testThemeSettingsTheEditorCannotShowAnymoreAreKept(): void
    {
        $draft = $this->normalizer->normalize(CatalogFactory::create(), 'home', ['theme' => ['values' => ['primary' => '#d6336c']]], [
            LayoutStorageInterface::THEME_ZONE => ['settings' => ['primary' => '#000000', 'absent' => 5]],
        ]);

        self::assertSame([LayoutStorageInterface::THEME_ZONE => ['settings' => ['absent' => 5, 'primary' => '#d6336c']]], $draft->documents);
    }

    public function testThemeSettingsWithoutValuesAreEmpty(): void
    {
        $draft = $this->normalizer->normalize(CatalogFactory::create(), 'home', ['theme' => ['values' => []]], []);

        self::assertSame([LayoutStorageInterface::THEME_ZONE => []], $draft->documents);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $zones
     * @param array<string, array<string, mixed>> $stored
     *
     * @return array<string, array<string, mixed>>
     */
    private function documents(string $page, array $zones, array $stored = []): array
    {
        return $this->normalizer->normalize(CatalogFactory::create(), $page, [
            'zones' => array_map(static fn (array $sections): array => ['revision' => '', 'sections' => $sections], $zones),
        ], $stored, ['en_US', 'es_ES'])->documents;
    }

    /**
     * @param list<array<string, mixed>> $sections
     *
     * @return array<string, mixed>
     */
    private function home(array $sections): array
    {
        return $this->documents('home', [self::HOOK => $sections])[self::HOOK];
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array<string, mixed>|null
     */
    private function section(array $document, string $name): ?array
    {
        /** @var array<string, array<string, mixed>> $sections */
        $sections = $document['sections'] ?? [];

        return $sections[$name] ?? null;
    }

    /**
     * @param list<array<string, mixed>> $blocks what the editor sends for an added section
     *
     * @return mixed what is stored
     */
    private function blocks(array $blocks): mixed
    {
        return $this->section($this->home([['id' => 'custom_b', 'type' => 'hero', 'blocks' => $blocks]]), 'custom_b')['blocks'] ?? null;
    }
}
