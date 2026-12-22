<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ShippedFontsTest extends KernelTestCase
{
    private const PUBLIC_PREFIX = 'bundles/odiseosyliusthemeeditorplugin/';

    public function testEveryFileIsAWoff2WithItsLicenseBeside(): void
    {
        /** @var SectionCatalog $catalog */
        $catalog = self::getContainer()->get('odiseo_theme_editor.catalog');
        $public = dirname(__DIR__, 3) . '/Resources/public/';
        $files = 0;

        foreach ($catalog->getFonts() as $code => $font) {
            foreach ($font['files'] as $file) {
                self::assertStringStartsWith(self::PUBLIC_PREFIX, $file, $code);
                $path = $public . substr($file, strlen(self::PUBLIC_PREFIX));
                self::assertFileExists($path);
                self::assertSame('wOF2', file_get_contents($path, length: 4), $path);
                self::assertFileExists(dirname($path) . '/LICENSE');
                ++$files;
            }
        }

        self::assertSame(20, $files);
    }

    public function testTheFourOfBeforeKeepTheirCodes(): void
    {
        /** @var SectionCatalog $catalog */
        $catalog = self::getContainer()->get('odiseo_theme_editor.catalog');

        self::assertSame(['theme', 'system', 'serif', 'mono'], array_slice(array_keys($catalog->getFonts()), 0, 4));
        self::assertNull($catalog->getFonts()['theme']['family']);
    }

    public function testHeadingsFollowTheTextOrTakeAFontThatSetsSomething(): void
    {
        /** @var SectionCatalog $catalog */
        $catalog = self::getContainer()->get('odiseo_theme_editor.catalog');
        $fields = $catalog->getThemeFields();

        self::assertSame('theme', array_key_first($fields['font_body']['options'] ?? []));
        self::assertSame('body', array_key_first($fields['font_heading']['options'] ?? []));
        self::assertArrayNotHasKey('theme', $fields['font_heading']['options'] ?? []);
        self::assertArrayHasKey('lora', $fields['font_heading']['options'] ?? []);
    }
}
