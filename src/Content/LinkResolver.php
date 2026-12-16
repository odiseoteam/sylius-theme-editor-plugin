<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

/** Turns the value of a link field into a URL of the shop, in the visitor's locale. */
final class LinkResolver implements ResetInterface
{
    private const FALLBACK = '#';

    /** @var array<string, string> */
    private array $resolved = [];

    public function __construct(
        private readonly LinkCatalog $catalog,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LocaleContextInterface $localeContext,
    ) {
    }

    public function resolve(?string $value): string
    {
        $value = trim((string) $value);
        if (1 !== preg_match(FieldCleaner::REFERENCE_PATTERN, $value)) {
            return '' === $value ? self::FALLBACK : $value;
        }

        return $this->resolved[$value] ??= $this->url($value);
    }

    public function reset(): void
    {
        $this->resolved = [];
    }

    private function url(string $reference): string
    {
        if (LinkCatalog::HOME === $reference) {
            return $this->urlGenerator->generate('sylius_shop_homepage');
        }

        $resource = $this->catalog->find($reference);
        $slug = null === $resource ? null : $this->catalog->slug($resource, $this->localeContext->getLocaleCode());
        if (null === $resource || null === $slug) {
            return self::FALLBACK;
        }

        return $this->urlGenerator->generate(match (true) {
            $resource instanceof ProductInterface => 'sylius_shop_product_show',
            $resource instanceof TaxonInterface => 'sylius_shop_product_index',
            default => 'odiseo_theme_editor_shop_page_show',
        }, ['slug' => $slug]);
    }
}
