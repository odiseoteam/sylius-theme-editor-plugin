<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProvider;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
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
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly LayoutProvider $layoutProvider,
        private readonly Presets $presets,
    ) {
    }

    public function __invoke(string $type): Response
    {
        $catalog = $this->catalogs->current();
        $definition = $catalog->getSectionType($type);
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

        $section = new SectionOverride('preview', $type, settings: $settings, props: $props, blocks: $this->presets->sectionBlocks($catalog, $type));
        $this->layoutProvider->addTransient(self::HOOK, new ZoneLayout(sections: ['preview' => $section]));

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/shop/section_preview.html.twig', ['hook_name' => self::HOOK]));
    }
}
