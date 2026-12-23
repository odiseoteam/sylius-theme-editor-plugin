<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Assistant\InvalidChangesException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\RequestException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeReader;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeWriter;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Tests\Odiseo\SyliusThemeEditorPlugin\Functional\ThemeEditorTestCase;

/** @phpstan-import-type PageDraft from ThemeReader */
final class ThemeWriterTest extends ThemeEditorTestCase
{
    use ReadsPagesTrait;

    private const HEADING = self::HOME . '|hero_test|heading_test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->addSpanish();
        $this->signInAsAdmin();
    }

    public function testASectionWithBlocksReachesTheDraftAndNotTheShop(): void
    {
        ['added' => $added, 'page' => $page] = $this->change([[
            'action' => 'add', 'type' => 'hero', 'after' => self::HOME . '|banner', 'values' => ['height' => 'large'],
            'blocks' => [['type' => 'heading', 'values' => ['text' => 'Written by an assistant']]],
        ]]);

        $hero = $this->node($page, $added[0]);
        self::assertSame('hero', $hero['type']);
        self::assertTrue($page['hasDraft']);

        $this->client->request('GET', $page['previewUrl'] ?? '');
        self::assertSelectorTextContains('body', 'Written by an assistant');
        self::assertSame('banner', $this->renderedSections(self::HOME)[0]);
        self::assertSame(explode('|', $added[0])[1], $this->renderedSections(self::HOME)[1]);
        $this->shop();
        self::assertSelectorTextNotContains('body', 'Written by an assistant');
        self::assertNotNull($this->storage()->assistantRun(new LayoutScope('channel:FASHION_WEB')));
    }

    public function testASectionBringsItsPresetAsInTheEditor(): void
    {
        ['added' => $added, 'page' => $page] = $this->change([['action' => 'add', 'type' => 'faq']]);

        self::assertNotEmpty($this->node($page, $added[0])['children'] ?? []);
    }

    public function testNothingIsSavedWhenOneChangeIsWrong(): void
    {
        $revision = $this->read()['revision'];

        try {
            $this->change([
                ['action' => 'update', 'key' => self::HOME . '|banner', 'visible' => false],
                ['action' => 'update', 'key' => self::HOME . '|latest_deals', 'values' => ['limit' => 99]],
            ]);
            self::fail('The changes have to be refused.');
        } catch (InvalidChangesException $exception) {
            self::assertSame([['change' => 1, 'field' => 'limit', 'message' => 'It has to be a whole number from 1 to 12.']], $exception->errors);
        }

        self::assertSame($revision, $this->read()['revision']);
        self::assertFalse($this->read()['hasDraft']);
    }

    public function testAnOldRevisionIsRefused(): void
    {
        $revision = $this->read()['revision'];
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('By a person')]);

        $this->expectException(RequestException::class);
        $this->expectExceptionMessage('read it again');

        $this->writer()->changePage(null, 'home', $revision, [['action' => 'update', 'key' => self::HOME . '|banner', 'visible' => false]], null);
    }

    public function testWritingInALanguageLeavesTheOthers(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('New season')]);

        $page = $this->change([['action' => 'update', 'key' => self::HEADING, 'values' => ['text' => 'Nueva temporada']]], 'es_ES')['page'];

        self::assertSame('es_ES', $page['language']);
        self::assertSame(['text' => 'Nueva temporada'], $this->node($page, self::HEADING)['values']);
        self::assertSame([], $page['missingTranslations']);
        self::assertSame(['text' => 'New season'], $this->node($this->read(), self::HEADING)['values']);
        $this->publish();
        $this->shop('/es_ES/');
        self::assertSelectorTextContains('body', 'Nueva temporada');
        $this->shop('/en_US/');
        self::assertSelectorTextContains('body', 'New season');
    }

    public function testTheContentOfAMissingPluginStays(): void
    {
        $lost = ['type' => 'gone', 'settings' => ['text' => 'From another plugin']];
        $scope = new LayoutScope('channel:FASHION_WEB');
        $this->storage()->saveDraft($scope, [self::HOME => ['order' => ['banner', 'gone_1', 'latest_deals', 'new_collection', 'latest_products'], 'sections' => ['gone_1' => $lost]]], []);

        $this->change([['action' => 'update', 'key' => self::HOME . '|banner', 'visible' => false]]);

        /** @var array{order: list<string>, sections: array<string, mixed>} $document */
        $document = $this->storage()->working($scope)[self::HOME];
        self::assertEquals($lost, $document['sections']['gone_1']);
        self::assertSame('gone_1', $document['order'][1]);
    }

    public function testASectionWithContentOfAMissingPluginDoesNotLeaveItsZone(): void
    {
        $scope = new LayoutScope('channel:FASHION_WEB');
        $hero = ['type' => 'hero', 'blocks' => [['id' => 'gone', 'type' => 'reviews_of_a_plugin', 'settings' => ['stars' => 5]]]];
        $this->storage()->saveDraft($scope, [self::HOME => ['order' => ['hero_1', 'banner', 'latest_deals', 'new_collection', 'latest_products'], 'sections' => ['hero_1' => $hero]]], []);

        $this->change([['action' => 'move', 'key' => self::HOME . '|hero_1', 'after' => self::HOME . '|banner']]);
        self::assertStringContainsString('reviews_of_a_plugin', json_encode($this->storage()->working($scope), \JSON_THROW_ON_ERROR));

        $this->expectException(InvalidChangesException::class);
        $this->expectExceptionMessage('a plugin that is not installed');
        $this->change([['action' => 'move', 'key' => self::HOME . '|hero_1', 'parent' => 'sylius_shop.base.header']]);
    }

    public function testRichTextIsSanitizedAndSaid(): void
    {
        ['sanitized' => $sanitized, 'page' => $page] = $this->change([['action' => 'add', 'type' => 'hero', 'blocks' => [['type' => 'text', 'values' => ['text' => '<p onclick="alert(1)">Hi</p><script>alert(1)</script>']]]]]);

        self::assertSame('<p>Hi</p>', $sanitized[0]['stored'] ?? null);
        self::assertSame(['text' => '<p>Hi</p>'], array_intersect_key((array) $this->node($page, $sanitized[0]['key'])['values'], ['text' => true]));
    }

    public function testOnlyTheZonesThatChangeAreSaved(): void
    {
        $this->change([['action' => 'update', 'key' => self::HOME . '|banner', 'visible' => false]]);

        self::assertSame([self::HOME], array_keys($this->storage()->working(new LayoutScope('channel:FASHION_WEB'))));
    }

    public function testAStyleAndAValueOverIt(): void
    {
        $this->saveTheme(['logo' => '/media/theme-editor/logo.svg', 'page_width' => 1200]);

        $theme = $this->writer()->changeSettings(null, ['radius' => 2], 'botanic');

        $settings = (array) $theme['settings'];
        self::assertSame(2, $settings['radius']);
        self::assertSame('lora', $settings['font_heading']);
        self::assertSame('#2f6b4f', $settings['primary']);
        self::assertSame('/media/theme-editor/logo.svg', $settings['logo']);
        self::assertArrayNotHasKey('page_width', $settings);
        self::assertTrue($theme['hasDraft']);
    }

    public function testASettingGoesBackToTheOneOfTheShop(): void
    {
        $this->saveTheme(['radius' => 12, 'page_width' => 1200]);

        $theme = $this->writer()->changeSettings(null, ['radius' => null], null);

        self::assertEquals((object) ['page_width' => 1200], $theme['settings']);
    }

    public function testInvalidSettingsAreSaid(): void
    {
        try {
            $this->writer()->changeSettings(null, ['radius' => 99, 'nope' => 1], null);
            self::fail('The settings have to be refused.');
        } catch (InvalidChangesException $exception) {
            self::assertSame([
                ['field' => 'radius', 'message' => 'It has to be a whole number from 0 to 24.'],
                ['field' => 'nope', 'message' => 'There is no such setting.'],
            ], $exception->errors);
        }

        $this->expectExceptionMessage('"nope"');
        $this->writer()->changeSettings(null, [], 'nope');
    }

    /**
     * @param list<mixed> $changes
     *
     * @return array{added: list<string>, sanitized: list<array{key: string, field: string, stored: mixed}>, page: PageDraft}
     */
    private function change(array $changes, ?string $locale = null): array
    {
        return $this->writer()->changePage(null, 'home', $this->read()['revision'], $changes, $locale);
    }

    /** @return PageDraft */
    private function read(): array
    {
        return $this->reader()->page(null, 'home', null, null);
    }

    private function writer(): ThemeWriter
    {
        /** @var ThemeWriter $writer */
        $writer = static::getContainer()->get('odiseo_theme_editor.assistant.theme_writer');

        return $writer;
    }

    private function storage(): LayoutStorageInterface
    {
        /** @var LayoutStorageInterface $storage */
        $storage = static::getContainer()->get('odiseo_theme_editor.layout.storage');

        return $storage;
    }
}
