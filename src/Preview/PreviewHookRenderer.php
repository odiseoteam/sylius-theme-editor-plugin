<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\TwigHooks\Hook\Renderer\HookRendererInterface;

/**
 * In preview, marks each editable page hook so the editor can swap it, and loads the bridge script
 * that talks to the editor.
 */
final class PreviewHookRenderer implements HookRendererInterface
{
    private const JAVASCRIPTS_HOOK = 'sylius_shop.base#javascripts';

    public function __construct(
        private readonly HookRendererInterface $inner,
        private readonly PreviewContext $previewContext,
        private readonly SectionCatalog $catalog,
    ) {
    }

    public function render(array $hookNames, array $hookContext = []): string
    {
        $html = $this->inner->render($hookNames, $hookContext);
        if (!$this->previewContext->isPreview()) {
            return $html;
        }

        foreach ($hookNames as $hookName) {
            if ($this->catalog->isPageHook($hookName)) {
                return sprintf('<div data-te-hook="%s">%s</div>', htmlspecialchars($hookName, \ENT_QUOTES), $html);
            }
        }

        if (in_array(self::JAVASCRIPTS_HOOK, $hookNames, true)) {
            return $html . $this->bridge();
        }

        return $html;
    }

    private function bridge(): string
    {
        return sprintf(
            '<style>%s</style><script>%s</script>',
            (string) file_get_contents(\dirname(__DIR__, 2) . '/assets/preview/bridge.css'),
            (string) file_get_contents(\dirname(__DIR__, 2) . '/assets/preview/bridge.js'),
        );
    }
}
