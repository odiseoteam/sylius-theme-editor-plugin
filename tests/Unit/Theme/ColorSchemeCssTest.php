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

        self::assertStringContainsString('--te-on-primary:#000000', $light);
        self::assertStringContainsString('--te-on-primary:#ffffff', $deep);
    }

    public function testTheLabelOfPrimaryButtonsCanBeTheOneOfTheShop(): void
    {
        $colors = ['background' => '#ffffff', 'text' => '#212529', 'primary' => '#22b99a'];

        $css = (new ColorSchemeCss())->scheme('default', $colors, '#ffffff');
        self::assertStringContainsString('--te-on-primary:#000000', $css);
        self::assertStringContainsString('--te-button-label:#ffffff', $css);
        self::assertStringContainsString('--te-button-label:#000000', (new ColorSchemeCss())->scheme('default', $colors));

        // Only at rest: Sylius leaves the other states to Bootstrap, which picks what reads better.
        $shared = (new ColorSchemeCss())->shared();
        self::assertStringContainsString('.te-scheme .btn-primary:is(:hover,:active,:focus-visible,:disabled,.active,.disabled){color:var(--te-on-primary)}', $shared);
        self::assertStringContainsString('--bs-btn-hover-color:var(--te-on-primary)', $shared);
        self::assertStringNotContainsString('--bs-btn-hover-color:var(--te-button-label)', $shared);
        self::assertStringContainsString('.te-scheme .btn-primary{color:var(--te-button-label)', $shared);
        self::assertStringContainsString('.te-scheme .btn-outline-primary{--bs-btn-color:var(--te-primary);--bs-btn-border-color:var(--te-primary);--bs-btn-hover-color:var(--te-on-primary)', $shared);
    }

    public function testANestedSchemeKeepsItsOwnButtons(): void
    {
        $css = new ColorSchemeCss();
        $outer = $css->scheme('dark', ['background' => '#18212f', 'text' => '#f8fafc', 'primary' => '#fbbf24']);
        $inner = $css->scheme('default', ['background' => '#ffffff', 'text' => '#111111', 'primary' => '#0f766e']);

        // Colors live on the scheme's own element: the nearest one wins, whatever the order of the rules.
        foreach ([$outer, $inner, $css->shared()] as $rules) {
            self::assertDoesNotMatchRegularExpression('/\.te-scheme--[a-z0-9_]+ [^{]*\{[^}]*#[0-9a-f]{6}/', $rules);
        }
        self::assertStringContainsString('--te-primary:#0f766e;--te-primary-hover:#0d645e;--te-on-primary:#ffffff', $inner);
        self::assertStringContainsString('.te-scheme .btn-primary{color:var(--te-button-label);--bs-btn-color:var(--te-button-label);--bs-btn-bg:var(--te-primary)', $css->shared());
    }

    public function testColorsSylusFixesFollowTheScheme(): void
    {
        $css = (new ColorSchemeCss())->shared();

        self::assertStringContainsString('.te-scheme .nav-link,.te-scheme .btn-transparent{color:var(--bs-body-color)}', $css);
        self::assertStringContainsString('.te-scheme .text-black{color:var(--bs-body-color)!important}', $css);
        self::assertStringContainsString('.te-scheme .bg-black{background-color:transparent!important}', $css);
        self::assertStringContainsString('.te-scheme .btn-transparent:hover{background-color:rgba(var(--te-text-rgb),.08)}', $css);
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
