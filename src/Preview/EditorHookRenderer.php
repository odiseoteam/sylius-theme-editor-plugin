<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Theme\ThemeCssBuilder;
use Sylius\TwigHooks\Hook\Renderer\HookRendererInterface;

/**
 * Adds the theme settings CSS to the shop. In preview it also marks each editable root hook, so the
 * editor can swap it, and loads the bridge that talks to the editor.
 */
final class EditorHookRenderer implements HookRendererInterface
{
    public const STYLE_ID = 'te-theme-style';

    private const STYLESHEETS_HOOK = 'sylius_shop.base#stylesheets';

    private const JAVASCRIPTS_HOOK = 'sylius_shop.base#javascripts';

    public function __construct(
        private readonly HookRendererInterface $inner,
        private readonly PreviewContext $previewContext,
        private readonly SectionCatalog $catalog,
        private readonly LayoutProviderInterface $layoutProvider,
        private readonly ThemeCssBuilder $themeCssBuilder,
    ) {
    }

    public function render(array $hookNames, array $hookContext = []): string
    {
        $html = $this->inner->render($hookNames, $hookContext);
        $preview = $this->previewContext->isPreview();

        if (in_array(self::STYLESHEETS_HOOK, $hookNames, true)) {
            $css = $this->themeCssBuilder->build($this->layoutProvider->getThemeSettings());

            return '' === $css && !$preview ? $html : $html . sprintf('<style id="%s">%s</style>', self::STYLE_ID, $css);
        }

        if (!$preview) {
            return $html;
        }

        foreach ($hookNames as $hookName) {
            if ($this->catalog->isRootHook($hookName)) {
                return Marker::wrapHook($hookName, $html);
            }
        }

        if (in_array(self::JAVASCRIPTS_HOOK, $hookNames, true)) {
            return $html . sprintf(
                '<style>%s</style><script>%s</script>',
                (string) file_get_contents(\dirname(__DIR__, 2) . '/assets/preview/bridge.css'),
                (string) file_get_contents(\dirname(__DIR__, 2) . '/assets/preview/bridge.js'),
            );
        }

        return $html;
    }
}
