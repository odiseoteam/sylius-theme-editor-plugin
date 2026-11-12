<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Shop URLs the editor loads. Preview ones carry a signed token.
 * POC: first enabled channel, its default locale and its latest product as the sample.
 *
 * @phpstan-import-type Page from SectionCatalog
 */
final class PreviewUrlGenerator
{
    public const TYPE_PLACEHOLDER = '__type__';

    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channelRepository
     * @param ProductRepositoryInterface<ProductInterface> $productRepository
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly PreviewToken $previewToken,
        private readonly ChannelRepositoryInterface $channelRepository,
        private readonly ProductRepositoryInterface $productRepository,
    ) {
    }

    /**
     * @param Page $page
     *
     * @return array{previewUrl: string, storeUrl: string, sectionPreviewUrl: string}|null null when there is nothing to preview
     */
    public function generate(array $page): ?array
    {
        $channel = $this->channelRepository->findOneBy(['enabled' => true]);
        $locale = $channel instanceof ChannelInterface ? $channel->getDefaultLocale()?->getCode() : null;
        if (!$channel instanceof ChannelInterface || null === $locale) {
            return null;
        }

        $parameters = ['_locale' => $locale];
        if ('product' === $page['resource']) {
            $product = $this->productRepository->findLatestByChannel($channel, $locale, 1)[0] ?? null;
            $slug = $product instanceof ProductInterface ? $product->getTranslation($locale)->getSlug() : null;
            if (null === $slug) {
                return null;
            }
            $parameters['slug'] = $slug;
        }

        $token = [PreviewContext::QUERY_PARAMETER => $this->previewToken->create()];

        return [
            'previewUrl' => $this->urlGenerator->generate($page['route'], $parameters + $token),
            'storeUrl' => $this->urlGenerator->generate($page['route'], $parameters),
            'sectionPreviewUrl' => $this->urlGenerator->generate('odiseo_theme_editor_shop_section_preview', ['_locale' => $locale, 'type' => self::TYPE_PLACEHOLDER] + $token),
        ];
    }
}
