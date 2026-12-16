<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Catalog;

use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/** The pages, sections, blocks and settings available to a layout. */
interface SectionCatalogProviderInterface
{
    public function forScope(LayoutScope $scope): SectionCatalog;

    /** The one of the shop page being rendered. */
    public function current(): SectionCatalog;
}
