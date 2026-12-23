<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;

/** Turns the stored theme settings into CSS over the Bootstrap variables the shop theme uses. */
final class ThemeCssBuilder
{
    /** What Sylius writes on its primary buttons at rest, whatever their color. */
    private const SHOP_BUTTON_LABEL = '#ffffff';

    private const HEADINGS = 'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6';

    public function __construct(
        private readonly ColorSchemeCss $schemeCss,
        private readonly FontFaceCss $fontFaceCss,
    ) {
    }

    /** @param array<string, mixed> $settings */
    public function build(array $settings, SectionCatalog $catalog): string
    {
        $rules = [];

        $page = [];
        foreach (SectionCatalog::SCHEME_ROLES as $role) {
            $color = $this->color($settings[$role] ?? null);
            if (null !== $color) {
                $page[$role] = $color;
            }
        }
        $rules[] = $this->schemeCss->page($page);

        // Every scheme is written: any section may pick one.
        if ([] !== $catalog->getColorSchemes()) {
            $rules[] = $this->schemeCss->shared();
        }
        foreach ($catalog->getColorSchemes() as $code => $scheme) {
            $colors = $scheme['colors'];
            foreach (SectionCatalog::SCHEME_ROLES as $role) {
                $colors[$role] = $this->color($settings[SectionCatalog::schemeField($code, $role)] ?? null) ?? strtolower($colors[$role]);
            }
            $isShopButton = SectionCatalog::DEFAULT_SCHEME === $code && !isset($page['primary']);
            $rules[] = $this->schemeCss->scheme($code, $colors, $isShopButton ? self::SHOP_BUTTON_LABEL : null);
        }

        $root = [];
        $fonts = $catalog->getFonts();
        $body = $fonts[is_string($settings['font_body'] ?? null) ? $settings['font_body'] : ''] ?? null;
        $heading = $fonts[is_string($settings['font_heading'] ?? null) ? $settings['font_heading'] : ''] ?? null;
        $used = [];
        if (null !== $body && null !== $body['family']) {
            $root[] = '--bs-body-font-family:' . $body['family'];
            $rules[] = 'body{font-family:var(--bs-body-font-family)}';
            $used[$body['family']] = $body;
        }
        if (null !== $heading && null !== $heading['family']) {
            $rules[] = sprintf('%s{font-family:%s}', self::HEADINGS, $heading['family']);
            $used[$heading['family']] = $heading;
        }
        array_unshift($rules, $this->fontFaceCss->build(array_values($used)));

        $size = $this->integer($settings['base_size'] ?? null, 12, 24);
        if (null !== $size) {
            $rules[] = sprintf(':root{font-size:%dpx}', $size);
        }

        $weight = ['normal' => 400, 'bold' => 700][is_string($settings['heading_weight'] ?? null) ? $settings['heading_weight'] : ''] ?? null;
        if (null !== $weight) {
            $rules[] = sprintf('%s{font-weight:%d}', self::HEADINGS, $weight);
        }

        $radius = $this->integer($settings['radius'] ?? null, 0, 48);
        if (null !== $radius) {
            $rules[] = sprintf('.btn{--bs-btn-border-radius:%dpx}', $radius);
        }

        $width = $this->integer($settings['page_width'] ?? null, 600, 2400);
        if (null !== $width) {
            $rules[] = sprintf('@media (min-width:1200px){.container{max-width:%dpx}}', $width);
        }

        if ([] !== $root) {
            $rules[] = ':root{' . implode(';', $root) . '}';
        }

        return implode("\n", array_filter($rules));
    }

    private function color(mixed $value): ?string
    {
        return is_string($value) && 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : null;
    }

    private function integer(mixed $value, int $min, int $max): ?int
    {
        return is_int($value) && $value >= $min && $value <= $max ? $value : null;
    }
}
