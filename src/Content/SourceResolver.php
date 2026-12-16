<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Contracts\Service\ResetInterface;

/** Fills the fields of a block that are connected to a dynamic source with the data of the page. */
final class SourceResolver implements ResetInterface
{
    /** @var array<string, object|null> */
    private array $fromRequest = [];

    /** @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository */
    public function __construct(
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly RichTextSanitizer $sanitizer,
        private readonly RequestStack $requestStack,
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly LocaleContextInterface $localeContext,
    ) {
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, string> $bindings
     * @param array<string, mixed>|\ArrayAccess<string, mixed> $context what the hook of the section received
     *
     * @return array<string, mixed>
     */
    public function apply(string $blockType, array $settings, array $bindings, array|\ArrayAccess $context): array
    {
        $fields = [] === $bindings ? [] : ($this->catalogs->current()->getBlockType($blockType)['fields'] ?? []);
        foreach ($bindings as $name => $binding) {
            $value = $this->value($binding, $context);
            $settings[$name] = 'richtext' === ($fields[$name]['type'] ?? null) ? $value : $this->sanitizer->toText($value);
        }

        return $settings;
    }

    public function reset(): void
    {
        $this->fromRequest = [];
    }

    /** @param array<string, mixed>|\ArrayAccess<string, mixed> $context */
    private function value(string $binding, array|\ArrayAccess $context): string
    {
        $field = $this->catalogs->current()->getSourceField($binding);
        $source = explode('.', $binding)[0];
        $object = $context[$source] ?? $this->fromRequest($source);
        if (null === $field || !is_object($object)) {
            return '';
        }

        try {
            $value = $this->propertyAccessor->getValue($object, $field['path']);
        } catch (\Throwable) {
            return '';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /** The category page does not hand its taxon to the hooks: it is read from the route. */
    private function fromRequest(string $source): ?object
    {
        if ('taxon' !== $source) {
            return null;
        }
        if (!array_key_exists($source, $this->fromRequest)) {
            $slug = $this->requestStack->getMainRequest()?->attributes->get('slug');
            $this->fromRequest[$source] = is_string($slug) ? $this->taxonRepository->findOneBySlug($slug, $this->localeContext->getLocaleCode()) : null;
        }

        return $this->fromRequest[$source];
    }
}
