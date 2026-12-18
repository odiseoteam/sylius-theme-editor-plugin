<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

/**
 * The CSS of a color scheme, over the Bootstrap variables the shop theme uses. Colors arrive
 * validated. Borders, muted text, surfaces, hover and the text of buttons come from the three.
 */
final class ColorSchemeCss
{
    private const HOVER = 0.85;

    /**
     * The colors chosen for the page, on :root. What was not chosen stays as the shop has it.
     *
     * @param array{background?: string, text?: string, primary?: string} $colors
     */
    public function page(array $colors): string
    {
        $variables = $this->variables($colors);
        if ([] === $variables) {
            return '';
        }

        return ':root{' . implode(';', $variables) . '}' . $this->rules('', $colors);
    }

    /** @param array{background: string, text: string, primary: string} $colors */
    public function scheme(string $code, array $colors): string
    {
        $prefix = '.te-scheme--' . $code . ' ';

        return sprintf('.te-scheme--%s{%s}', $code, implode(';', $this->variables($colors)))
            . $this->rules($prefix, $colors)
            // Sylius paints a few things black or light gray whatever the theme says.
            . sprintf('%1$s.bg-black{background-color:transparent!important}%1$s.text-black{color:var(--bs-body-color)!important}', $prefix)
            . sprintf('%s.btn-transparent:hover{background-color:rgba(%s,.08)}', $prefix, Color::rgb($colors['text']));
    }

    /**
     * @param array{background?: string, text?: string, primary?: string} $colors
     *
     * @return list<string>
     */
    private function variables(array $colors): array
    {
        $variables = [];
        $background = $colors['background'] ?? null;
        $text = $colors['text'] ?? null;
        $primary = $colors['primary'] ?? null;

        if (null !== $background) {
            $variables[] = $this->pair('--bs-body-bg', $background);
        }
        if (null !== $text) {
            $rgb = Color::rgb($text);
            $variables[] = $this->pair('--bs-body-color', $text);
            $variables[] = '--bs-heading-color:' . $text;
            $variables[] = $this->pair('--bs-emphasis-color', $text);
            $variables[] = sprintf('--bs-secondary-color:rgba(%s,.75)', $rgb);
            $variables[] = sprintf('--bs-border-color:rgba(%s,.18)', $rgb);
        }
        if (null !== $background && null !== $text) {
            $surface = Color::mix($background, $text, 0.08);
            $variables[] = $this->pair('--bs-secondary-bg', $surface);
            $variables[] = $this->pair('--bs-tertiary-bg', $surface);
            $variables[] = '--bs-light-rgb:' . Color::rgb($surface);
        }
        if (null !== $primary) {
            $hover = Color::darken($primary, self::HOVER);
            $variables[] = $this->pair('--bs-primary', $primary);
            $variables[] = $this->pair('--bs-link-color', $primary);
            $variables[] = $this->pair('--bs-link-hover-color', $hover);
        }

        return $variables;
    }

    /** @param array{background?: string, text?: string, primary?: string} $colors */
    private function rules(string $prefix, array $colors): string
    {
        $rules = '';
        $primary = $colors['primary'] ?? null;
        if (null !== $primary) {
            $hover = Color::darken($primary, self::HOVER);
            $label = Color::readableOn($primary);
            // Sylius sets the text of primary buttons to white outside the variables.
            $rules .= sprintf(
                '%1$s.btn-primary{color:%4$s;--bs-btn-color:%4$s;--bs-btn-bg:%2$s;--bs-btn-border-color:%2$s;--bs-btn-hover-color:%4$s;--bs-btn-hover-bg:%3$s;--bs-btn-hover-border-color:%3$s;--bs-btn-active-color:%4$s;--bs-btn-active-bg:%3$s;--bs-btn-active-border-color:%3$s;--bs-btn-disabled-color:%4$s;--bs-btn-disabled-bg:%2$s;--bs-btn-disabled-border-color:%2$s}',
                $prefix,
                $primary,
                $hover,
                $label,
            );
            $rules .= sprintf(
                '%1$s.btn-outline-primary{--bs-btn-color:%2$s;--bs-btn-border-color:%2$s;--bs-btn-hover-color:%3$s;--bs-btn-hover-bg:%2$s;--bs-btn-hover-border-color:%2$s;--bs-btn-active-color:%3$s;--bs-btn-active-bg:%2$s;--bs-btn-active-border-color:%2$s}',
                $prefix,
                $primary,
                $label,
            );
        }
        if (null !== ($colors['text'] ?? null)) {
            $rules .= sprintf('%1$s.nav-link,%1$s.btn-transparent{color:var(--bs-body-color)}%1$s.nav-link:hover,%1$s.text-primary-emphasis{color:var(--bs-link-color)!important}', $prefix);
        }

        return $rules;
    }

    private function pair(string $name, string $hex): string
    {
        return sprintf('%1$s:%2$s;%1$s-rgb:%3$s', $name, $hex, Color::rgb($hex));
    }
}
