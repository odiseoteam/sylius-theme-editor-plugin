<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Theme\ColorSchemeCss;
use Odiseo\SyliusThemeEditorPlugin\Theme\ThemeCssBuilder;
use PHPUnit\Framework\TestCase;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class ThemeCssBuilderTest extends TestCase
{
    private ThemeCssBuilder $builder;

    private SectionCatalog $catalog;

    protected function setUp(): void
    {
        $this->builder = new ThemeCssBuilder(new ColorSchemeCss());
        $this->catalog = CatalogFactory::create();
    }

    public function testNothingChosenLeavesThePageAsItIs(): void
    {
        $css = $this->builder->build([], $this->catalog);

        self::assertStringNotContainsString(':root', $css);
        self::assertStringContainsString('.te-scheme--dark{--bs-body-bg:#18212f', $css);
    }

    public function testOneColorChosenLeavesTheOthersAsTheShopHasThem(): void
    {
        $css = $this->builder->build(['primary' => '#D6336C'], $this->catalog);

        self::assertStringContainsString(':root{--bs-primary:#d6336c', $css);
        self::assertStringNotContainsString(':root{--bs-body-bg', $css);
    }

    public function testTheShopSchemeOfASectionFollowsThePage(): void
    {
        $css = $this->builder->build(['background' => '#101010'], $this->catalog);

        self::assertStringContainsString('.te-scheme--default{--bs-body-bg:#101010', $css);
        self::assertStringContainsString('--bs-body-color:#212529', $css);
    }

    public function testASchemeColorChosenReplacesItsOriginal(): void
    {
        $css = $this->builder->build(['scheme_dark_background' => '#000000'], $this->catalog);

        self::assertStringContainsString('.te-scheme--dark{--bs-body-bg:#000000', $css);
    }

    public function testItMapsTheOtherSettingsToBootstrapVariables(): void
    {
        $css = $this->builder->build(['radius' => 12, 'font_body' => 'serif', 'page_width' => 1400], $this->catalog);

        self::assertStringContainsString('.btn{--bs-btn-border-radius:12px}', $css);
        self::assertStringContainsString('--bs-body-font-family:Georgia', $css);
        self::assertStringContainsString('.container{max-width:1400px}', $css);
    }

    public function testItIgnoresValuesThatCouldBreakOutOfTheStylesheet(): void
    {
        $css = $this->builder->build([
            'primary' => 'red}</style><script>',
            'scheme_dark_text' => 'red}</style><script>',
            'radius' => '12px}',
            'font_body' => 'x;}',
            'base_size' => 900,
        ], $this->catalog);

        self::assertStringNotContainsString(':root', $css);
        self::assertStringNotContainsString('<', $css);
        self::assertStringContainsString('.te-scheme--dark{--bs-body-bg:#18212f;--bs-body-bg-rgb:24,33,47;--bs-body-color:#f8fafc', $css);
    }
}
