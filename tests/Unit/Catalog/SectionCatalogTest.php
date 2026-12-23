<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Catalog;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use PHPUnit\Framework\TestCase;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class SectionCatalogTest extends TestCase
{
    public function testTheShopSchemeKeepsTheKeysOfThePageColors(): void
    {
        self::assertSame('primary', SectionCatalog::schemeField('default', 'primary'));
        self::assertSame('scheme_dark_primary', SectionCatalog::schemeField('dark', 'primary'));
    }

    public function testEverySchemeColorIsAThemeField(): void
    {
        $fields = CatalogFactory::create()->getThemeFields();

        self::assertSame('color', $fields['primary']['type']);
        self::assertSame('color', $fields['scheme_dark_background']['type']);
        self::assertSame('color', $fields['scheme_dark_text']['type']);
        self::assertArrayHasKey('radius', $fields);
    }

    public function testAStyleIsFlattenedIntoThemeSettings(): void
    {
        $presets = CatalogFactory::create()->getThemePresets();

        self::assertSame('Night', $presets['night']['label']);
        self::assertSame([
            'background' => '#ffffff',
            'text' => '#111111',
            'primary' => '#0f766e',
            'scheme_dark_background' => '#000000',
            'scheme_dark_text' => '#eeeeee',
            'scheme_dark_primary' => '#fbbf24',
            'radius' => 4,
        ], $presets['night']['values']);
    }

    public function testContentChangesPerLanguageAndDesignDoesNot(): void
    {
        foreach (['text', 'textarea', 'richtext', 'image', 'link', 'url'] as $type) {
            self::assertTrue(SectionCatalog::isTranslatable(['label' => 'A', 'type' => $type]), $type);
        }
        foreach (['range', 'number', 'toggle', 'select', 'segmented', 'color', 'color_scheme', 'font', 'header'] as $type) {
            self::assertFalse(SectionCatalog::isTranslatable(['label' => 'A', 'type' => $type]), $type);
        }
    }

    public function testAFieldCanSayWhetherItChangesPerLanguage(): void
    {
        self::assertFalse(SectionCatalog::isTranslatable(['label' => 'A', 'type' => 'text', 'translatable' => false]));
        self::assertTrue(SectionCatalog::isTranslatable(['label' => 'A', 'type' => 'select', 'translatable' => true]));
        self::assertFalse(SectionCatalog::isTranslatable(['label' => 'A', 'type' => 'header', 'translatable' => true]));
    }

    public function testItListsTheSchemes(): void
    {
        $schemes = CatalogFactory::create()->getColorSchemes();

        self::assertSame(['default', 'dark'], array_keys($schemes));
        self::assertSame('#18212f', $schemes['dark']['colors']['background']);
    }
}
