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
 * Signed shop URLs the editor loads: the whole page in the iframe and one hook for partial refreshes.
 * POC: first enabled channel, its default locale and its latest product as the sample.
 *
 * @phpstan-import-type Page from SectionCatalog
 */
final class PreviewUrlGenerator
{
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
     * @return array{previewUrl: string, hookUrl: string}|null null when there is nothing to preview
     */
    public function generate(array $page): ?array
    {
        $channel = $this->channelRepository->findOneBy(['enabled' => true]);
        $locale = $channel instanceof ChannelInterface ? $channel->getDefaultLocale()?->getCode() : null;
        if (!$channel instanceof ChannelInterface || null === $locale) {
            return null;
        }

        $token = $this->previewToken->create();
        $pageParameters = ['_locale' => $locale, PreviewContext::QUERY_PARAMETER => $token];
        $hookParameters = ['_locale' => $locale, 'hook' => $page['hook'], PreviewContext::QUERY_PARAMETER => $token];

        if ('product' === $page['resource']) {
            $product = $this->productRepository->findLatestByChannel($channel, $locale, 1)[0] ?? null;
            $slug = $product instanceof ProductInterface ? $product->getTranslation($locale)->getSlug() : null;
            if (null === $slug) {
                return null;
            }
            $pageParameters['slug'] = $slug;
            $hookParameters['product'] = $slug;
        }

        return [
            'previewUrl' => $this->urlGenerator->generate($page['route'], $pageParameters),
            'hookUrl' => $this->urlGenerator->generate('odiseo_theme_editor_shop_render_hook', $hookParameters),
        ];
    }
}
