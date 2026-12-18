<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;

/** Turns the stored theme settings into CSS over the Bootstrap variables the shop theme uses. */
final class ThemeCssBuilder
{
    private const FONTS = [
        'system' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'serif' => 'Georgia, "Times New Roman", Times, serif',
        'mono' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
    ];

    public function __construct(private readonly ColorSchemeCss $schemeCss)
    {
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
        foreach ($catalog->getColorSchemes() as $code => $scheme) {
            $colors = $scheme['colors'];
            foreach (SectionCatalog::SCHEME_ROLES as $role) {
                $colors[$role] = $this->color($settings[SectionCatalog::schemeField($code, $role)] ?? null) ?? strtolower($colors[$role]);
            }
            $rules[] = $this->schemeCss->scheme($code, $colors);
        }

        $root = [];
        $font = self::FONTS[is_string($settings['font_body'] ?? null) ? $settings['font_body'] : ''] ?? null;
        if (null !== $font) {
            $root[] = '--bs-body-font-family:' . $font;
            $rules[] = 'body{font-family:var(--bs-body-font-family)}';
        }

        $size = $this->integer($settings['base_size'] ?? null, 12, 24);
        if (null !== $size) {
            $rules[] = sprintf(':root{font-size:%dpx}', $size);
        }

        $weight = ['normal' => 400, 'bold' => 700][is_string($settings['heading_weight'] ?? null) ? $settings['heading_weight'] : ''] ?? null;
        if (null !== $weight) {
            $rules[] = sprintf('h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6{font-weight:%d}', $weight);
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
