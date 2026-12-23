<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Odiseo\SyliusThemeEditorPlugin\Entity\PageTranslationInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Describes a content page with what was written for it or, failing that, with what the page itself says. */
final class PageMetadataBuilder
{
    private const ROUTE = 'odiseo_theme_editor_shop_page_show';

    private const DESCRIPTION_LENGTH = 160;

    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
    ) {
    }

    public function build(PageInterface $page): PageMetadata
    {
        $locale = $this->localeContext->getLocaleCode();
        $translation = $page->getTranslation($locale);
        $title = $translation->getMetaTitle() ?? (string) $translation->getTitle();
        $description = $translation->getMetaDescription() ?? $this->summary((string) $translation->getContent());
        if ($page->isHiddenFromSearch()) {
            return new PageMetadata($title, $description, null, [], null);
        }

        $url = $this->urlGenerator->generate(self::ROUTE, ['slug' => $translation->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL);

        return new PageMetadata($title, $description, $url, $this->alternates($page), $this->structuredData($page, $translation, $title, $description, $url, $locale));
    }

    /** The beginning of the body, cut at a word unless that would leave too little. */
    private function summary(string $html): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->sanitizer->toText($this->sanitizer->sanitize($html))));
        if (mb_strlen($text) > self::DESCRIPTION_LENGTH) {
            $cut = mb_substr($text, 0, self::DESCRIPTION_LENGTH - 1);
            $space = ' ' === mb_substr($text, self::DESCRIPTION_LENGTH - 1, 1) ? false : mb_strrpos($cut, ' ');
            $text = rtrim(false !== $space && $space > self::DESCRIPTION_LENGTH / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,;:.') . '…';
        }

        return '' === $text ? null : $text;
    }

    /** @return array<string, string> */
    private function alternates(PageInterface $page): array
    {
        $channel = $this->channelContext->getChannel();
        if (!$channel instanceof ChannelInterface) {
            return [];
        }

        $slugs = [];
        foreach ($page->getTranslations() as $translation) {
            if ($translation instanceof PageTranslationInterface && null !== $translation->getSlug()) {
                $slugs[(string) $translation->getLocale()] = $translation->getSlug();
            }
        }

        $alternates = [];
        foreach ($channel->getLocales() as $locale) {
            $code = (string) $locale->getCode();
            if (!isset($slugs[$code])) {
                continue;
            }
            $url = $this->urlGenerator->generate(self::ROUTE, ['slug' => $slugs[$code], '_locale' => $code], UrlGeneratorInterface::ABSOLUTE_URL);
            // A shop that keeps the language in the session has one address for all of them.
            if (!str_contains($url, '/' . $code . '/')) {
                return [];
            }
            $alternates[$this->language($code)] = $url;
        }
        if (count($alternates) < 2) {
            return [];
        }

        $default = $alternates[$this->language((string) $channel->getDefaultLocale()?->getCode())] ?? null;

        return $alternates + (null === $default ? [] : ['x-default' => $default]);
    }

    /** @return array<string, mixed> */
    private function structuredData(PageInterface $page, PageTranslationInterface $translation, string $title, ?string $description, string $url, string $locale): array
    {
        $shop = [
            'name' => (string) $this->channelContext->getChannel()->getName(),
            'url' => $this->urlGenerator->generate('sylius_shop_homepage', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ];

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => $title,
            'description' => $description,
            'url' => $url,
            'inLanguage' => $this->language($locale),
            'datePublished' => $page->getCreatedAt()?->format(\DATE_ATOM),
            'dateModified' => ($translation->getUpdatedAt() ?? $page->getUpdatedAt() ?? $page->getCreatedAt())?->format(\DATE_ATOM),
            'isPartOf' => ['@type' => 'WebSite'] + $shop,
            'publisher' => ['@type' => 'Organization'] + $shop,
        ], static fn (mixed $value): bool => null !== $value);
    }

    private function language(string $locale): string
    {
        return str_replace('_', '-', $locale);
    }
}
