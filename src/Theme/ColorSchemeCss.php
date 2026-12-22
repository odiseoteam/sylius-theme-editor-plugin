<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

/**
 * The CSS of a color scheme, over the Bootstrap variables the shop theme uses. Colors arrive
 * validated. Borders, muted text, surfaces, hover and the text of buttons come from the three.
 */
final class ColorSchemeCss
{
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

    /**
     * A scheme only sets variables on its own element, so a scheme inside another one wins over it:
     * the rules that use them are the same for all, in shared().
     *
     * @param array{background: string, text: string, primary: string} $colors
     * @param string|null $buttonLabel the color of the text of primary buttons at rest; the one that reads better when null
     */
    public function scheme(string $code, array $colors, ?string $buttonLabel = null): string
    {
        $variables = $this->variables($colors);
        $variables[] = '--te-primary:' . $colors['primary'];
        $variables[] = '--te-primary-hover:' . Color::hover($colors['primary']);
        $variables[] = '--te-on-primary:' . Color::readableOn($colors['primary']);
        $variables[] = '--te-button-label:' . ($buttonLabel ?? Color::readableOn($colors['primary']));
        $variables[] = '--te-text-rgb:' . Color::rgb($colors['text']);

        return sprintf('.te-scheme--%s{%s}', $code, implode(';', $variables));
    }

    /** The rules of every scheme, over the variables each one sets. Written once. */
    public function shared(): string
    {
        return $this->buttons('.te-scheme ', 'var(--te-primary)', 'var(--te-primary-hover)', 'var(--te-button-label)', 'var(--te-on-primary)')
            // At rest only: the other states of a button are Bootstrap's, as in the page.
            . '.te-scheme .btn-primary:is(:hover,:active,:focus-visible,:disabled,.active,.disabled){color:var(--te-on-primary)}'
            . $this->textRules('.te-scheme ')
            // Sylius paints a few things black or light gray whatever the theme says.
            . '.te-scheme .bg-black{background-color:transparent!important}.te-scheme .text-black{color:var(--bs-body-color)!important}'
            . '.te-scheme .btn-transparent:hover{background-color:rgba(var(--te-text-rgb),.08)}';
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
            $hover = Color::hover($primary);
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
            $rules .= $this->buttons($prefix, $primary, Color::hover($primary), Color::readableOn($primary), Color::readableOn($primary));
        }
        if (null !== ($colors['text'] ?? null)) {
            $rules .= $this->textRules($prefix);
        }

        return $rules;
    }

    private function buttons(string $prefix, string $primary, string $hover, string $label, string $readable): string
    {
        // Sylius sets the text of primary buttons to white outside the variables.
        return sprintf(
            '%1$s.btn-primary{color:%4$s;--bs-btn-color:%4$s;--bs-btn-bg:%2$s;--bs-btn-border-color:%2$s;--bs-btn-hover-color:%5$s;--bs-btn-hover-bg:%3$s;--bs-btn-hover-border-color:%3$s;--bs-btn-active-color:%5$s;--bs-btn-active-bg:%3$s;--bs-btn-active-border-color:%3$s;--bs-btn-disabled-color:%5$s;--bs-btn-disabled-bg:%2$s;--bs-btn-disabled-border-color:%2$s}',
            $prefix,
            $primary,
            $hover,
            $label,
            $readable,
        ) . sprintf(
            '%1$s.btn-outline-primary{--bs-btn-color:%2$s;--bs-btn-border-color:%2$s;--bs-btn-hover-color:%3$s;--bs-btn-hover-bg:%2$s;--bs-btn-hover-border-color:%2$s;--bs-btn-active-color:%3$s;--bs-btn-active-bg:%2$s;--bs-btn-active-border-color:%2$s}',
            $prefix,
            $primary,
            $readable,
        );
    }

    private function textRules(string $prefix): string
    {
        return sprintf('%1$s.nav-link,%1$s.btn-transparent{color:var(--bs-body-color)}%1$s.nav-link:hover,%1$s.text-primary-emphasis{color:var(--bs-link-color)!important}', $prefix);
    }

    private function pair(string $name, string $hex): string
    {
        return sprintf('%1$s:%2$s;%1$s-rgb:%3$s', $name, $hex, Color::rgb($hex));
    }
}
