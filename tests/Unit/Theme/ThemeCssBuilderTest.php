<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Theme;

use Odiseo\SyliusThemeEditorPlugin\Theme\ThemeCssBuilder;
use PHPUnit\Framework\TestCase;

final class ThemeCssBuilderTest extends TestCase
{
    public function testItIsEmptyWithoutSettings(): void
    {
        self::assertSame('', (new ThemeCssBuilder())->build([]));
    }

    public function testItMapsSettingsToBootstrapVariables(): void
    {
        $css = (new ThemeCssBuilder())->build(['primary' => '#D6336C', 'radius' => 12, 'font_body' => 'serif', 'page_width' => 1400]);

        self::assertStringContainsString('--bs-primary:#d6336c;--bs-primary-rgb:214,51,108', $css);
        self::assertStringContainsString('.btn-primary{--bs-btn-bg:#d6336c', $css);
        self::assertStringContainsString('.btn{--bs-btn-border-radius:12px}', $css);
        self::assertStringContainsString('--bs-body-font-family:Georgia', $css);
        self::assertStringContainsString('.container{max-width:1400px}', $css);
    }

    public function testItIgnoresValuesThatCouldBreakOutOfTheStylesheet(): void
    {
        $css = (new ThemeCssBuilder())->build(['primary' => 'red}</style><script>', 'radius' => '12px}', 'font_body' => 'x;}', 'base_size' => 900]);

        self::assertSame('', $css);
    }
}
