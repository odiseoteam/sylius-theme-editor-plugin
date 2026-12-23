<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class ThemeEditorExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('odiseo_theme_editor_rich_text', [ThemeEditorRuntime::class, 'richText'], ['is_safe' => ['html']]),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('odiseo_theme_editor_link', [ThemeEditorRuntime::class, 'link']),
            new TwigFunction('odiseo_theme_editor_video', [ThemeEditorRuntime::class, 'video']),
            new TwigFunction('odiseo_theme_editor_block_settings', [ThemeEditorRuntime::class, 'blockSettings']),
            new TwigFunction('odiseo_theme_editor_scheme', [ThemeEditorRuntime::class, 'scheme']),
            new TwigFunction('odiseo_theme_editor_logo', [ThemeEditorRuntime::class, 'logo']),
            new TwigFunction('odiseo_theme_editor_favicon', [ThemeEditorRuntime::class, 'favicon']),
            new TwigFunction('odiseo_theme_editor_page_metadata', [ThemeEditorRuntime::class, 'pageMetadata']),
        ];
    }
}
