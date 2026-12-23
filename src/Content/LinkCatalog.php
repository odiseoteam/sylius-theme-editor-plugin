<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Odiseo\SyliusThemeEditorPlugin\Repository\PageRepositoryInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;

/**
 * Shop resources a link field can point to. A link is stored as a reference ("product:CODE"), so it
 * follows the resource when its slug changes and resolves in the locale of whoever visits.
 */
final class LinkCatalog
{
    /** A link to a resource of the shop: resolved to its URL when the page renders. */
    public const REFERENCE_PATTERN = '/^(home|(product|taxon|page):[A-Za-z0-9_.\-]{1,255})$/';

    public const HOME = 'home';

    public const TYPES = ['product', 'taxon', 'page'];

    private const LIMIT = 12;

    /**
     * @param ProductRepositoryInterface<ProductInterface> $productRepository
     * @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository
     */
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly PageRepositoryInterface $pageRepository,
    ) {
    }

    /** @return list<array{value: string, label: string}> */
    public function search(string $type, string $query, string $locale): array
    {
        $items = match ($type) {
            'product' => $this->productRepository->findByNamePart($query, $locale, self::LIMIT),
            'taxon' => $this->taxonRepository->findByNamePart($query, $locale, self::LIMIT),
            'page' => $this->pageRepository->findByTitlePart($query, $locale, self::LIMIT),
            default => [],
        };

        $results = [];
        foreach ($items as $item) {
            $code = $item->getCode();
            if (null !== $code && (!$item instanceof TaxonInterface || !$item->isRoot())) {
                $results[] = ['value' => $type . ':' . $code, 'label' => $this->name($item, $locale) ?? $code];
            }
        }

        return $results;
    }

    /** The name of what a reference points to; null when it is not a reference or the resource is gone. */
    public function label(string $reference, string $locale): ?string
    {
        $resource = $this->find($reference);

        return null === $resource ? null : ($this->name($resource, $locale) ?? $resource->getCode());
    }

    public function find(string $reference): ProductInterface|TaxonInterface|PageInterface|null
    {
        [$type, $code] = explode(':', $reference, 2) + [1 => ''];
        if ('' === $code) {
            return null;
        }

        $resource = match ($type) {
            'product' => $this->productRepository->findOneByCode($code),
            'taxon' => $this->taxonRepository->findOneBy(['code' => $code]),
            'page' => $this->pageRepository->findOneByCode($code),
            default => null,
        };

        return $resource instanceof ProductInterface || $resource instanceof TaxonInterface || $resource instanceof PageInterface ? $resource : null;
    }

    /** Null when it is not translated: the shop looks slugs up by language, and the one of another would not be found. */
    public function slug(ProductInterface|TaxonInterface|PageInterface $resource, string $locale): ?string
    {
        $translation = $resource->getTranslation($locale);

        return $locale === $translation->getLocale() ? $translation->getSlug() : null;
    }

    private function name(ProductInterface|TaxonInterface|PageInterface $resource, string $locale): ?string
    {
        if ($resource instanceof PageInterface) {
            return $resource->getTranslation($locale)->getTitle();
        }

        return $resource->getTranslation($locale)->getName();
    }
}
