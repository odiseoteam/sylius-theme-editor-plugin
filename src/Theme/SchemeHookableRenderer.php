<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\Metadata\HookableMetadata;
use Sylius\TwigHooks\Hookable\Renderer\HookableRendererInterface;

/** Wraps in its scheme a section whose template knows nothing about schemes: Sylius's, or a component. */
final class SchemeHookableRenderer implements HookableRendererInterface
{
    public function __construct(
        private readonly HookableRendererInterface $inner,
        private readonly SectionCatalogProviderInterface $catalogs,
    ) {
    }

    public function render(AbstractHookable $hookable, HookableMetadata $metadata): string
    {
        $html = $this->inner->render($hookable, $metadata);
        $scheme = $hookable->configuration[LayoutApplier::WRAP_KEY] ?? null;
        if (!is_string($scheme) || 1 !== preg_match('/^[a-z0-9_]+$/', $scheme)) {
            return $html;
        }

        // Sylius leaves room only below the sections of a page; header and footer need none.
        $section = $this->catalogs->current()->isGroupHook($hookable->hookName) ? '' : ' te-scheme-section';

        return sprintf('<div class="te-scheme te-scheme--%s%s">%s</div>', $scheme, $section, $html);
    }
}
