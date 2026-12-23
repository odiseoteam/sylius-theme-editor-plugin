<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkCatalog;
use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Repository\PageRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Shop URLs the editor loads. Preview ones carry a signed token. Pages that show a resource are
 * previewed with the one the merchant picked, or with a sample.
 *
 * @phpstan-import-type Page from SectionCatalog
 */
final class PreviewUrlGenerator
{
    public const TYPE_PLACEHOLDER = '__type__';

    /** @param ProductRepositoryInterface<ProductInterface> $productRepository */
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly PreviewToken $previewToken,
        private readonly LinkCatalog $linkCatalog,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly PageRepositoryInterface $pageRepository,
    ) {
    }

    /**
     * @param Page $page
     * @param string|null $locale the default one of the channel when null
     *
     * @return array{previewUrl: string, storeUrl: string, sectionPreviewUrl: string, previewResource: array{type: string, code: string, label: string}|null}|null null when there is nothing to preview
     */
    public function generate(ChannelInterface $channel, array $page, ?string $resourceCode = null, ?string $locale = null): ?array
    {
        $locale ??= $channel->getDefaultLocale()?->getCode();
        if (null === $locale) {
            return null;
        }

        $parameters = ['_locale' => $locale];
        $previewResource = null;
        if (null !== $page['resource']) {
            $resource = $this->resource($page['resource'], $resourceCode, $channel, $locale);
            $slug = null === $resource ? null : $this->linkCatalog->slug($resource, $locale);
            if (null === $resource || null === $slug) {
                return null;
            }
            $parameters['slug'] = $slug;
            $reference = $page['resource'] . ':' . $resource->getCode();
            $previewResource = ['type' => $page['resource'], 'code' => (string) $resource->getCode(), 'label' => $this->linkCatalog->label($reference, $locale) ?? $slug];
        }

        $token = [PreviewContext::QUERY_PARAMETER => $this->previewToken->create((string) $channel->getCode())];

        return [
            'previewUrl' => $this->urlGenerator->generate($page['route'], $parameters + $token),
            'storeUrl' => $this->host($channel) . $this->urlGenerator->generate($page['route'], $parameters),
            'sectionPreviewUrl' => $this->urlGenerator->generate('odiseo_theme_editor_shop_section_preview', ['_locale' => $locale, 'type' => self::TYPE_PLACEHOLDER] + $token),
            'previewResource' => $previewResource,
        ];
    }

    /** Empty when the channel answers on the host of the editor. */
    private function host(ChannelInterface $channel): string
    {
        $hostname = (string) $channel->getHostname();

        return in_array($hostname, ['', $this->urlGenerator->getContext()->getHost()], true) ? '' : '//' . $hostname;
    }

    private function resource(string $type, ?string $code, ChannelInterface $channel, string $locale): ProductInterface|TaxonInterface|PageInterface|null
    {
        $picked = null === $code ? null : $this->linkCatalog->find($type . ':' . $code);
        if (null !== $picked && $this->isTranslated($picked, $locale) && (!$picked instanceof ProductInterface || $picked->hasChannel($channel))) {
            return $picked;
        }

        if ('product' === $type) {
            $product = $this->productRepository->findLatestByChannel($channel, $locale, 1)[0] ?? null;

            return $product instanceof ProductInterface ? $product : null;
        }

        if ('taxon' === $type) {
            foreach ($channel->getMenuTaxon()?->getChildren() ?? [] as $taxon) {
                if ($taxon instanceof TaxonInterface && $this->isTranslated($taxon, $locale)) {
                    return $taxon;
                }
            }

            return null;
        }

        return $this->pageRepository->findLatestEnabled($locale);
    }

    private function isTranslated(ProductInterface|TaxonInterface|PageInterface $resource, string $locale): bool
    {
        return null !== $this->linkCatalog->slug($resource, $locale);
    }
}
