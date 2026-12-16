<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Catalog;

use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/** Every layout has the same catalog: the one in the bundle configuration. */
final class ConfiguredSectionCatalogProvider implements SectionCatalogProviderInterface
{
    public function __construct(private readonly SectionCatalog $catalog)
    {
    }

    public function forScope(LayoutScope $scope): SectionCatalog
    {
        return $this->catalog;
    }

    public function current(): SectionCatalog
    {
        return $this->catalog;
    }
}
