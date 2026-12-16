<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Odiseo\SyliusThemeEditorPlugin\Layout\DbalLayoutProvider;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/** Renders a section type with its defaults on a bare shop page: the thumbnail of the section picker. */
final class SectionPreviewAction
{
    public const HOOK = 'sylius_shop.theme_editor_preview';

    public function __construct(
        private readonly Environment $twig,
        private readonly PreviewContext $previewContext,
        private readonly SectionCatalog $catalog,
        private readonly DbalLayoutProvider $layoutProvider,
        private readonly Presets $presets,
    ) {
    }

    public function __invoke(string $type): Response
    {
        $definition = $this->catalog->getSectionType($type);
        if (null === $definition || !$this->previewContext->isPreview()) {
            throw new NotFoundHttpException();
        }

        $settings = $props = [];
        foreach ($this->presets->defaults($definition['fields']) as $name => $value) {
            if (SectionCatalog::TARGET_PROPS === ($definition['fields'][$name]['target'] ?? SectionCatalog::TARGET_SETTINGS)) {
                $props[$name] = $value;
            } else {
                $settings[$name] = $value;
            }
        }

        $this->layoutProvider->addTransient(new SectionOverride(self::HOOK, 'preview', $type, 0, false, $settings, $props, $this->presets->sectionBlocks($type)));

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/shop/section_preview.html.twig', ['hook_name' => self::HOOK]));
    }
}
