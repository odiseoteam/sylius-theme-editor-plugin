<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\Metadata\HookableMetadata;
use Sylius\TwigHooks\Hookable\Renderer\HookableRendererInterface;

/** In preview, marks every section the editor reaches so it can be selected in the iframe. */
final class PreviewHookableRenderer implements HookableRendererInterface
{
    public function __construct(
        private readonly HookableRendererInterface $inner,
        private readonly PreviewContext $previewContext,
        private readonly SectionCatalogProviderInterface $catalogs,
    ) {
    }

    public function render(AbstractHookable $hookable, HookableMetadata $metadata): string
    {
        $html = $this->inner->render($hookable, $metadata);
        if (null === $this->catalogs->current()->depthOf($hookable->hookName) || !$this->previewContext->isPreview()) {
            return $html;
        }

        return Marker::wrapNode(Marker::nodeKey($hookable->hookName, $hookable->name), $html);
    }
}
