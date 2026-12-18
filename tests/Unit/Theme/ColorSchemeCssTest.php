<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Theme;

use Odiseo\SyliusThemeEditorPlugin\Theme\ColorSchemeCss;
use PHPUnit\Framework\TestCase;

final class ColorSchemeCssTest extends TestCase
{
    public function testASchemeSetsEveryVariableOnItsClass(): void
    {
        $css = (new ColorSchemeCss())->scheme('dark', ['background' => '#18212f', 'text' => '#f8fafc', 'primary' => '#fbbf24']);

        self::assertStringContainsString('.te-scheme--dark{--bs-body-bg:#18212f;--bs-body-bg-rgb:24,33,47', $css);
        self::assertStringContainsString('--bs-body-color:#f8fafc', $css);
        self::assertStringContainsString('--bs-heading-color:#f8fafc', $css);
        self::assertStringContainsString('--bs-primary:#fbbf24', $css);
        self::assertStringContainsString('--bs-border-color:rgba(248,250,252,.18)', $css);
        self::assertStringContainsString('--bs-secondary-color:rgba(248,250,252,.75)', $css);
    }

    public function testButtonTextReadsOnThePrimaryColor(): void
    {
        $light = (new ColorSchemeCss())->scheme('dark', ['background' => '#18212f', 'text' => '#f8fafc', 'primary' => '#fbbf24']);
        $deep = (new ColorSchemeCss())->scheme('brand', ['background' => '#ffffff', 'text' => '#111111', 'primary' => '#0f766e']);

        self::assertStringContainsString('.te-scheme--dark .btn-primary{color:#000000;--bs-btn-color:#000000', $light);
        self::assertStringContainsString('.te-scheme--brand .btn-primary{color:#ffffff;--bs-btn-color:#ffffff', $deep);
    }

    public function testColorsSylusFixesFollowTheScheme(): void
    {
        $css = (new ColorSchemeCss())->scheme('dark', ['background' => '#18212f', 'text' => '#f8fafc', 'primary' => '#fbbf24']);

        self::assertStringContainsString('.te-scheme--dark .nav-link,.te-scheme--dark .btn-transparent{color:var(--bs-body-color)}', $css);
        self::assertStringContainsString('.te-scheme--dark .text-black{color:var(--bs-body-color)!important}', $css);
        self::assertStringContainsString('.te-scheme--dark .bg-black{background-color:transparent!important}', $css);
    }

    public function testThePageGetsOnlyWhatWasChosen(): void
    {
        $css = (new ColorSchemeCss())->page(['primary' => '#d6336c']);

        self::assertStringContainsString(':root{--bs-primary:#d6336c;--bs-primary-rgb:214,51,108', $css);
        self::assertStringContainsString('.btn-primary{color:#ffffff;', $css);
        self::assertStringNotContainsString('--bs-body-bg', $css);
        self::assertStringNotContainsString('.nav-link', $css);
        self::assertSame('', (new ColorSchemeCss())->page([]));
    }

    public function testThePageTextColorReachesWhatSyliusFixes(): void
    {
        $css = (new ColorSchemeCss())->page(['text' => '#222222']);

        self::assertStringContainsString(':root{--bs-body-color:#222222', $css);
        self::assertStringContainsString('.nav-link,.btn-transparent{color:var(--bs-body-color)}', $css);
    }
}
