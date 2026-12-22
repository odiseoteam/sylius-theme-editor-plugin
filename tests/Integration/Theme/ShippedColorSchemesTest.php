<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Theme\Color;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ShippedColorSchemesTest extends KernelTestCase
{
    public function testTheShopSchemeAndThreeMoreAreShipped(): void
    {
        self::assertSame(['default', 'soft', 'dark', 'brand'], array_keys(self::catalog()->getColorSchemes()));
    }

    public function testTextReadsInEveryScheme(): void
    {
        foreach (self::catalog()->getColorSchemes() as $code => $scheme) {
            ['background' => $background, 'text' => $text] = $scheme['colors'];
            self::assertGreaterThanOrEqual(4.5, Color::contrast($text, $background), $code);
        }
    }

    private static function catalog(): SectionCatalog
    {
        /** @var SectionCatalog $catalog */
        $catalog = self::getContainer()->get('odiseo_theme_editor.catalog');

        return $catalog;
    }
}
