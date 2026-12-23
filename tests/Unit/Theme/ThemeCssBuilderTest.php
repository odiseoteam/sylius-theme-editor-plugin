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
        $this->builder = new ThemeCssBuilder(new ColorSchemeCss(), FontFaceCssTest::css());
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

    public function testTheShopSchemeHasTheButtonsOfThePage(): void
    {
        // Sylius writes white on its green, whatever reads better, until a color is chosen.
        self::assertSame('#ffffff', $this->buttonLabel([], 'default'));
        self::assertSame('#ffffff', $this->buttonLabel(['primary' => 'green'], 'default'));
        self::assertSame('#000000', $this->buttonLabel(['primary' => '#fbbf24'], 'default'));
        self::assertSame('#000000', $this->buttonLabel([], 'dark'));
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

    public function testOnlyTheChosenFontsAreDeclared(): void
    {
        self::assertStringNotContainsString('@font-face', $this->builder->build([], $this->catalog));

        $css = $this->builder->build(['font_body' => 'manrope', 'font_heading' => 'lora'], $this->catalog);

        self::assertSame(4, substr_count($css, '@font-face'));
        self::assertStringContainsString("--bs-body-font-family:'Manrope', system-ui, sans-serif", $css);
        self::assertStringContainsString("h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6{font-family:'Lora', Georgia, serif}", $css);
    }

    public function testTheSameFontTwiceIsDeclaredOnce(): void
    {
        self::assertSame(2, substr_count($this->builder->build(['font_body' => 'lora', 'font_heading' => 'lora'], $this->catalog), '@font-face'));
    }

    public function testHeadingsFollowTheTextUnlessToldOtherwise(): void
    {
        $css = $this->builder->build(['font_body' => 'lora', 'font_heading' => 'body'], $this->catalog);

        self::assertStringNotContainsString('h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6{font-family', $css);
    }

    public function testAFontThatIsGoneIsIgnored(): void
    {
        self::assertStringNotContainsString('font-family', $this->builder->build(['font_body' => 'gone', 'font_heading' => 'gone'], $this->catalog));
        self::assertStringNotContainsString('font-family', $this->builder->build(['font_body' => 'theme'], $this->catalog));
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

    /** @param array<string, mixed> $settings */
    private function buttonLabel(array $settings, string $scheme): string
    {
        $css = $this->builder->build($settings, $this->catalog);
        self::assertSame(1, preg_match(sprintf('/\.te-scheme--%s\{[^}]*--te-button-label:(#[0-9a-f]{6})/', $scheme), $css, $match));

        return $match[1] ?? '';
    }
}
