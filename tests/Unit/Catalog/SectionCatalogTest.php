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

    public function testItListsTheSchemes(): void
    {
        $schemes = CatalogFactory::create()->getColorSchemes();

        self::assertSame(['default', 'dark'], array_keys($schemes));
        self::assertSame('#18212f', $schemes['dark']['colors']['background']);
    }
}
