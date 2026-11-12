<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

/** Turns the stored theme settings into CSS over the Bootstrap variables the shop theme uses. */
final class ThemeCssBuilder
{
    private const FONTS = [
        'system' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'serif' => 'Georgia, "Times New Roman", Times, serif',
        'mono' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
    ];

    /** @param array<string, mixed> $settings */
    public function build(array $settings): string
    {
        $root = [];
        $rules = [];

        $primary = $this->color($settings['primary'] ?? null);
        if (null !== $primary) {
            $dark = $this->darken($primary, 0.85);
            $root[] = sprintf('--bs-primary:%1$s;--bs-primary-rgb:%2$s;--bs-link-color:%1$s;--bs-link-color-rgb:%2$s;--bs-link-hover-color:%3$s;--bs-link-hover-color-rgb:%4$s', $primary, $this->rgb($primary), $dark, $this->rgb($dark));
            $rules[] = sprintf('.btn-primary{--bs-btn-bg:%1$s;--bs-btn-border-color:%1$s;--bs-btn-hover-bg:%2$s;--bs-btn-hover-border-color:%2$s;--bs-btn-active-bg:%2$s;--bs-btn-active-border-color:%2$s;--bs-btn-disabled-bg:%1$s;--bs-btn-disabled-border-color:%1$s}', $primary, $dark);
            $rules[] = sprintf('.btn-outline-primary{--bs-btn-color:%1$s;--bs-btn-border-color:%1$s;--bs-btn-hover-bg:%1$s;--bs-btn-hover-border-color:%1$s;--bs-btn-active-bg:%1$s;--bs-btn-active-border-color:%1$s}', $primary);
        }

        $background = $this->color($settings['background'] ?? null);
        if (null !== $background) {
            $root[] = sprintf('--bs-body-bg:%s;--bs-body-bg-rgb:%s', $background, $this->rgb($background));
        }

        $text = $this->color($settings['text'] ?? null);
        if (null !== $text) {
            $root[] = sprintf('--bs-body-color:%1$s;--bs-body-color-rgb:%2$s;--bs-heading-color:%1$s', $text, $this->rgb($text));
        }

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
            array_unshift($rules, ':root{' . implode(';', $root) . '}');
        }

        return implode("\n", $rules);
    }

    private function color(mixed $value): ?string
    {
        return is_string($value) && 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : null;
    }

    private function integer(mixed $value, int $min, int $max): ?int
    {
        return is_int($value) && $value >= $min && $value <= $max ? $value : null;
    }

    private function rgb(string $hex): string
    {
        return implode(',', array_map('hexdec', str_split(substr($hex, 1), 2)));
    }

    private function darken(string $hex, float $factor): string
    {
        return '#' . implode('', array_map(
            static fn (string $channel): string => str_pad(dechex((int) round(hexdec($channel) * $factor)), 2, '0', \STR_PAD_LEFT),
            str_split(substr($hex, 1), 2),
        ));
    }
}
