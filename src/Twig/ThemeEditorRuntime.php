<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Twig;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkResolver;
use Odiseo\SyliusThemeEditorPlugin\Content\PageMetadata;
use Odiseo\SyliusThemeEditorPlugin\Content\PageMetadataBuilder;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Content\SourceResolver;
use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProviderInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Twig\Extension\RuntimeExtensionInterface;

final class ThemeEditorRuntime implements RuntimeExtensionInterface
{
    private const IMAGE_PATTERN = '~^(https?://|/)~i';

    private const LOGO_WIDTH = [40, 320, 160];

    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly LinkResolver $linkResolver,
        private readonly SourceResolver $sourceResolver,
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly LayoutProviderInterface $layoutProvider,
        private readonly ChannelContextInterface $channelContext,
        private readonly PageMetadataBuilder $pageMetadataBuilder,
    ) {
    }

    public function pageMetadata(PageInterface $page): PageMetadata
    {
        return $this->pageMetadataBuilder->build($page);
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

    /** @return array{url: string, width: int, alt: string}|null null shows the shop's own logo */
    public function logo(): ?array
    {
        $settings = $this->layoutProvider->getThemeSettings();
        $url = $this->image($settings['logo'] ?? null);
        if (null === $url) {
            return null;
        }

        [$min, $max, $default] = self::LOGO_WIDTH;
        $width = $settings['logo_width'] ?? null;

        return [
            'url' => $url,
            'width' => is_int($width) && $width >= $min && $width <= $max ? $width : $default,
            'alt' => $this->channelName(),
        ];
    }

    public function favicon(): ?string
    {
        return $this->image($this->layoutProvider->getThemeSettings()['favicon'] ?? null);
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

    private function image(mixed $url): ?string
    {
        return is_string($url) && 1 === preg_match(self::IMAGE_PATTERN, $url) ? $url : null;
    }

    private function channelName(): string
    {
        try {
            return (string) $this->channelContext->getChannel()->getName();
        } catch (ChannelNotFoundException) {
            return '';
        }
    }
}
