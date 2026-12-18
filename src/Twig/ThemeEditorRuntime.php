<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Twig;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkResolver;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Content\SourceResolver;
use Twig\Extension\RuntimeExtensionInterface;

final class ThemeEditorRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly LinkResolver $linkResolver,
        private readonly SourceResolver $sourceResolver,
        private readonly SectionCatalogProviderInterface $catalogs,
    ) {
    }

    public function richText(mixed $html): string
    {
        return is_string($html) ? $this->sanitizer->sanitize($html) : '';
    }

    /**
     * How to play a video URL: an embedded player for YouTube and Vimeo, the file itself otherwise.
     *
     * @return array{kind: 'embed'|'file', src: string}|null
     */
    public function video(mixed $url): ?array
    {
        $url = is_string($url) ? trim($url) : '';
        if (1 === preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~', $url, $match)) {
            return ['kind' => 'embed', 'src' => 'https://www.youtube-nocookie.com/embed/' . $match[1]];
        }
        if (1 === preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $match)) {
            return ['kind' => 'embed', 'src' => 'https://player.vimeo.com/video/' . $match[1]];
        }

        return 1 === preg_match('~^(https?://|/)[^\s"<>]+$~', $url) ? ['kind' => 'file', 'src' => $url] : null;
    }

    /** The classes of a color scheme, or nothing when it is not one of the configured ones. */
    public function scheme(mixed $code): string
    {
        return is_string($code) && isset($this->catalogs->current()->getColorSchemes()[$code]) ? 'te-scheme te-scheme--' . $code : '';
    }

    public function link(mixed $value): string
    {
        return $this->linkResolver->resolve(is_string($value) ? $value : null);
    }

    /**
     * The settings of a block, with the fields connected to a dynamic source filled in.
     *
     * @param array{type: string, settings: array<string, mixed>, bindings: array<string, string>} $block
     * @param array<string, mixed>|\ArrayAccess<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function blockSettings(array $block, array|\ArrayAccess $context = []): array
    {
        return $this->sourceResolver->apply($block['type'], $block['settings'], $block['bindings'], $context);
    }
}
