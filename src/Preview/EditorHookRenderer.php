<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Theme\ThemeCssBuilder;
use Sylius\TwigHooks\Hook\Renderer\HookRendererInterface;

/**
 * Adds the theme settings CSS to the shop. In preview it also marks each editable root hook, so the
 * editor can swap it, and starts the controller that talks to the editor.
 */
final class EditorHookRenderer implements HookRendererInterface
{
    public const STYLE_ID = 'te-theme-style';

    private const STYLESHEETS_HOOK = 'sylius_shop.base#stylesheets';

    private const JAVASCRIPTS_HOOK = 'sylius_shop.base#javascripts';

    /** What the added sections and blocks need besides the theme's own styles. */
    private const BASE_CSS = '.te-block{margin:0}.te-cell{min-width:0}.te-rich>:last-child{margin-bottom:0}.te-ratio{object-fit:cover;width:100%}.te-scheme{background-color:var(--bs-body-bg);color:var(--bs-body-color)}.te-scheme-section{display:flow-root;padding-top:5rem}:has(>.te-logo){width:auto!important}.te-logo{max-width:100%;height:auto}';

    public function __construct(
        private readonly HookRendererInterface $inner,
        private readonly PreviewContext $previewContext,
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly LayoutProviderInterface $layoutProvider,
        private readonly ThemeCssBuilder $themeCssBuilder,
    ) {
    }

    public function render(array $hookNames, array $hookContext = []): string
    {
        $html = $this->inner->render($hookNames, $hookContext);
        $preview = $this->previewContext->isPreview();

        if (in_array(self::STYLESHEETS_HOOK, $hookNames, true)) {
            $css = self::BASE_CSS . $this->themeCssBuilder->build($this->layoutProvider->getThemeSettings(), $this->catalogs->current());

            return $html . sprintf('<style id="%s">%s</style>', self::STYLE_ID, $css);
        }

        if (!$preview) {
            return $html;
        }

        foreach ($hookNames as $hookName) {
            if ($this->catalogs->current()->isRootHook($hookName)) {
                return Marker::wrapHook($hookName, $html);
            }
        }

        if (in_array(self::JAVASCRIPTS_HOOK, $hookNames, true)) {
            return $html . '<div data-controller="theme-editor-preview" hidden></div>';
        }

        return $html;
    }
}
