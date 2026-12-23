<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Assistant\RequestException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeOptions;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeReader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Odiseo\SyliusThemeEditorPlugin\Functional\ThemeEditorTestCase;

/** @phpstan-import-type PageDraft from ThemeReader */
final class ThemeReaderTest extends ThemeEditorTestCase
{
    use ReadsPagesTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addSpanish();
        $this->signInAsAdmin();
    }

    public function testTheThemeSaysWhatCanBeEdited(): void
    {
        $this->saveTheme(['radius' => 12]);

        $theme = $this->reader()->theme(null);

        self::assertSame('FASHION_WEB', $theme['channel']);
        self::assertSame('en_US', $theme['defaultLanguage']);
        self::assertContains('FASHION_WEB', array_column($theme['channels'], 'code'));
        self::assertContains('home', array_column($theme['pages'], 'code'));
        self::assertContains('botanic', array_column($theme['styles'], 'code'));
        self::assertEquals((object) ['radius' => 12], $theme['settings']);
        self::assertTrue($theme['hasDraft']);
        self::assertStringStartsWith('http://localhost/admin/theme-editor/home', $theme['editorUrl']);

        $fields = array_column($theme['fields'], null, 'name');
        self::assertSame(['name' => 'radius', 'label' => 'Corner radius', 'type' => 'range', 'min' => 0, 'max' => 24, 'step' => 1, 'unit' => 'px'], $fields['radius']);
        self::assertSame('color', $fields['scheme_dark_primary']['type']);
        self::assertStringContainsString('Dark', $fields['scheme_dark_primary']['label']);
    }

    public function testThePageSaysOnlyWhatIsSet(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('New season')]);

        $home = $this->page();

        self::assertSame(['key' => self::HOME . '|banner', 'core' => true, 'label' => 'Main banner'], $this->node($home, self::HOME . '|banner'));
        self::assertSame([
            'key' => self::HOME . '|hero_test',
            'type' => 'hero',
            'label' => 'Hero',
            'children' => [['key' => self::HOME . '|hero_test|heading_test', 'type' => 'heading', 'label' => 'Heading', 'values' => ['text' => 'New season']]],
        ], $this->node($home, self::HOME . '|hero_test'));
    }

    public function testASectionOfSyliusSaysItsFieldsAndWhatItShows(): void
    {
        $deals = $this->node($this->page(), self::HOME . '|latest_deals');

        self::assertSame(['title', 'limit', 'scheme'], array_column((array) $deals['fields'], 'name'));
        self::assertArrayNotHasKey('values', $deals);
        self::assertArrayHasKey('title', (array) $deals['defaults']);
    }

    public function testHiddenAndRenamedSectionsSaySo(): void
    {
        $this->saveSections('home', self::HOME, [['label' => 'Promo'] + $this->coreSection('banner', false), ...array_slice($this->homeSections(), 1)]);

        $banner = $this->node($this->page(), self::HOME . '|banner');

        self::assertFalse($banner['visible']);
        self::assertSame('Promo', $banner['name']);
    }

    public function testTheTextsAreTheOnesOfTheLanguage(): void
    {
        $heading = ['id' => 'h', 'type' => 'heading', 'visible' => true, 'values' => ['text' => 'New season', 'size' => 'display'], 'translations' => ['es_ES' => ['text' => 'Nueva temporada']]];
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->addedSection('hero_test', 'hero', [], [$heading])]);
        $key = self::HOME . '|hero_test|h';

        self::assertEquals(['text' => 'New season', 'size' => 'display'], $this->node($this->page(), $key)['values']);
        self::assertEquals(['text' => 'Nueva temporada', 'size' => 'display'], $this->node($this->page('es_ES'), $key)['values']);
    }

    public function testTheDraftIsRead(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Published')]);
        $this->publish();
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Only in the draft')]);

        $home = $this->page();

        self::assertTrue($home['hasDraft']);
        self::assertSame(['text' => 'Only in the draft'], $this->node($home, self::HOME . '|hero_test|heading_test')['values']);
    }

    public function testTheRevisionChangesWithThePageAndOnlyWithIt(): void
    {
        $revision = $this->page()['revision'];

        $this->saveSections('cart', 'sylius_shop.cart.index.content', [$this->coreSection('form', false), $this->coreSection('suggested_products')]);
        self::assertSame($revision, $this->page()['revision']);

        $this->saveSections('home', 'sylius_shop.base.header', [$this->coreSection('top_bar', false), ...array_map($this->coreSection(...), ['content', 'navbar', 'flashes'])]);
        self::assertNotSame($revision, $this->page()['revision']);
    }

    public function testMissingTranslationsComeWithTheirText(): void
    {
        $this->saveSections('product', 'sylius_shop.product.show.content', [
            ...array_map($this->coreSection(...), ['header', 'info', 'product_listing']),
            $this->addedSection('hero_test', 'hero', [], [
                self::heading('missing', ['text' => 'New season', 'size' => 'display']),
                self::heading('done', ['text' => 'Sale'], ['translations' => ['es_ES' => ['text' => 'Rebajas']]]),
                self::heading('bound', ['text' => 'Unused'], ['bindings' => ['text' => 'product.name']]),
            ]),
        ]);

        $page = $this->reader()->page(null, 'product', null, null);
        $missing = array_column($page['missingTranslations'], null, 'key');
        $key = 'sylius_shop.product.show.content|hero_test|';

        self::assertSame([$key . 'missing' => ['key' => $key . 'missing', 'field' => 'text', 'text' => 'New season', 'languages' => ['es_ES']]], $missing);
        self::assertSame(['text' => 'product.name'], $this->node($page, $key . 'bound')['bindings']);
    }

    public function testTheAddressesAreAbsolute(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Only in the draft')]);

        $home = $this->page();

        self::assertStringStartsWith('http://localhost/admin/theme-editor/home', $home['editorUrl']);
        self::assertStringStartsWith('http://localhost/en_US/', $home['previewUrl'] ?? '');
        $this->client->request('GET', $home['previewUrl'] ?? '');
        self::assertSelectorTextContains('body', 'Only in the draft');
    }

    public function testOptionsWithoutTypesAreASummary(): void
    {
        $options = $this->options()->list(null);

        $sections = array_column($options['sections'], null, 'type');
        self::assertSame('Hero', $sections['hero']['label']);
        self::assertContains('heading', $sections['hero']['blocks']);
        self::assertArrayNotHasKey('fields', $sections['hero']);
        self::assertSame(['page'], $sections['hero']['goesIn']);
        self::assertSame(['section'], $sections['note']['goesIn']);
        self::assertContains('accordion_item', array_column($options['blocks'], null, 'type')['accordion']['blocks']);
    }

    public function testOptionsOfATypeBringLimitsAndChoices(): void
    {
        $options = $this->options()->list(null, ['spacer', 'heading']);

        self::assertSame(['spacer'], array_column($options['sections'], 'type'));
        self::assertEqualsCanonicalizing(['spacer', 'heading'], array_column($options['blocks'], 'type'));
        self::assertSame(
            [['name' => 'height', 'label' => 'Height', 'type' => 'range', 'min' => 8, 'max' => 160, 'step' => 4, 'unit' => 'px', 'default' => 48]],
            $options['sections'][0]['fields'] ?? null,
        );
        $heading = array_column(array_column($options['blocks'], null, 'type')['heading']['fields'] ?? [], null, 'name');
        self::assertArrayHasKey('display', $heading['size']['options'] ?? []);
        self::assertArrayHasKey('translatable', $heading['text']);
        self::assertArrayNotHasKey('translatable', $heading['size']);
    }

    /** @param \Closure(ThemeReader, ThemeOptions): mixed $read */
    #[DataProvider('provideUnknownNames')]
    public function testUnknownNamesSayWhichOnesThereAre(\Closure $read, string $name, string $known): void
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionMessageMatches(sprintf('/"%s".*%s/', $name, $known));

        $read($this->reader(), $this->options());
    }

    /** @return iterable<string, array{\Closure(ThemeReader, ThemeOptions): mixed, string, string}> */
    public static function provideUnknownNames(): iterable
    {
        yield 'channel' => [static fn (ThemeReader $reader): array => $reader->theme('nope'), 'nope', 'FASHION_WEB'];
        yield 'page' => [static fn (ThemeReader $reader): array => $reader->page(null, 'nope', null, null), 'nope', 'home'];
        yield 'language' => [static fn (ThemeReader $reader): array => $reader->page(null, 'home', 'xx_XX', null), 'xx_XX', 'en_US'];
        yield 'type' => [static fn (ThemeReader $reader, ThemeOptions $options): array => $options->list(null, ['nope']), 'nope', 'hero'];
    }

    public function testAProductToPreviewWithThatDoesNotExistIsRefused(): void
    {
        $this->expectException(RequestException::class);

        $this->reader()->page(null, 'product', null, 'nope');
    }

    /**
     * @param array<string, string> $values
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed>
     */
    private static function heading(string $id, array $values, array $more = []): array
    {
        return $more + ['id' => $id, 'type' => 'heading', 'visible' => true, 'values' => $values];
    }

    /** @return PageDraft */
    private function page(?string $locale = null): array
    {
        return $this->reader()->page(null, 'home', $locale, null);
    }
}
