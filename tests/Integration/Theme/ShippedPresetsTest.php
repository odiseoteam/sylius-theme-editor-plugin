<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Odiseo\SyliusThemeEditorPlugin\Theme\Color;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ShippedPresetsTest extends KernelTestCase
{
    public function testTheOriginalLookAndFourStylesAreShipped(): void
    {
        $presets = self::catalog()->getThemePresets();

        self::assertSame(['original', 'studio', 'botanic', 'coast', 'market'], array_keys($presets));
        self::assertSame([], $presets['original']['values']);
    }

    public function testEveryValueIsOneTheEditorWouldStore(): void
    {
        $catalog = self::catalog();
        $fields = $catalog->getThemeFields();
        $cleaner = new FieldCleaner(new RichTextSanitizer());

        foreach ($catalog->getThemePresets() as $code => $preset) {
            foreach ($preset['values'] as $name => $value) {
                self::assertArrayHasKey($name, $fields, $code);
                self::assertSame($value, $cleaner->clean($fields[$name], $value), $code . ' ' . $name);
            }
        }
    }

    public function testTextAndLinksReadInEverySchemeOfEveryStyle(): void
    {
        $catalog = self::catalog();

        foreach ($catalog->getThemePresets() as $code => $preset) {
            foreach (array_keys($catalog->getColorSchemes()) as $scheme) {
                $color = static function (string $role) use ($preset, $scheme, $catalog): string {
                    $chosen = $preset['values'][SectionCatalog::schemeField($scheme, $role)] ?? null;

                    return is_string($chosen) ? $chosen : $catalog->getColorSchemes()[$scheme]['colors'][$role];
                };
                self::assertGreaterThanOrEqual(4.5, Color::contrast($color('text'), $color('background')), $code . ' ' . $scheme . ' text');
                // Sylius's own green on white does not reach it: only the colors a style chooses are held to it.
                if (isset($preset['values'][SectionCatalog::schemeField($scheme, 'primary')])) {
                    self::assertGreaterThanOrEqual(4.5, Color::contrast($color('primary'), $color('background')), $code . ' ' . $scheme . ' primary');
                }
            }
        }
    }

    public function testNoStyleTouchesTheLogoOrTheIcon(): void
    {
        $catalog = self::catalog();
        $brand = array_keys($catalog->getThemeSettings()['brand']['fields']);
        self::assertFalse($catalog->getThemeSettings()['brand']['styled']);

        foreach ($catalog->getThemePresets() as $code => $preset) {
            self::assertSame([], array_intersect($brand, array_keys($preset['values'])), $code);
        }
    }

    private static function catalog(): SectionCatalog
    {
        /** @var SectionCatalog $catalog */
        $catalog = self::getContainer()->get('odiseo_theme_editor.catalog');

        return $catalog;
    }
}
