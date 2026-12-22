<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Theme;

use Odiseo\SyliusThemeEditorPlugin\Theme\FontFaceCss;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class FontFaceCssTest extends TestCase
{
    public function testItDeclaresOneFacePerSubset(): void
    {
        $css = self::css()->build([CatalogFactory::create()->getFonts()['lora']]);

        self::assertSame(2, substr_count($css, '@font-face'));
        self::assertStringContainsString("@font-face{font-family:'Lora';font-style:normal;font-weight:400 700;font-display:swap;src:url('/bundles/odiseosyliusthemeeditorplugin/fonts/lora/lora-latin.woff2') format('woff2');unicode-range:U+0000-00FF", $css);
        self::assertStringContainsString("lora-latin-ext.woff2') format('woff2');unicode-range:U+0100-02BA", $css);
    }

    public function testAFontWithoutFilesNeedsNoFace(): void
    {
        self::assertSame('', self::css()->build([CatalogFactory::create()->getFonts()['serif']]));
    }

    public function testTheFaceIsNamedAfterTheFirstQuotedFamily(): void
    {
        self::assertSame('Lora', FontFaceCss::name("'Lora', serif"));
        self::assertSame('Lora', FontFaceCss::name('"Lora", serif'));
        self::assertNull(FontFaceCss::name('Lora, serif'));
        self::assertNull(FontFaceCss::name(null));
    }

    public static function css(): FontFaceCss
    {
        return new FontFaceCss(new Packages(new PathPackage('', new EmptyVersionStrategy())));
    }
}
