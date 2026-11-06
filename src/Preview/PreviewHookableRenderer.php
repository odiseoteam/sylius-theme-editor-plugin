<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\Metadata\HookableMetadata;
use Sylius\TwigHooks\Hookable\Renderer\HookableRendererInterface;

/** In preview, wraps every section of an editable page hook so it can be selected in the iframe. */
final class PreviewHookableRenderer implements HookableRendererInterface
{
    public function __construct(
        private readonly HookableRendererInterface $inner,
        private readonly PreviewContext $previewContext,
        private readonly SectionCatalog $catalog,
    ) {
    }

    public function render(AbstractHookable $hookable, HookableMetadata $metadata): string
    {
        $html = $this->inner->render($hookable, $metadata);
        if (!$this->catalog->isPageHook($hookable->hookName) || !$this->previewContext->isPreview()) {
            return $html;
        }

        return sprintf('<div data-te-section="%s">%s</div>', htmlspecialchars($hookable->name, \ENT_QUOTES), $html);
    }
}
