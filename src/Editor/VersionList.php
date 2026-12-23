<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutHistoryInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The published versions, as the editor shows them. */
final class VersionList
{
    public function __construct(
        private readonly LayoutHistoryInterface $history,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return list<array{id: int, publishedAt: string|null, author: string|null, changes: list<string>}> */
    public function build(SectionCatalog $catalog, LayoutScope $scope): array
    {
        $labels = $this->labels($catalog);
        $versions = [];
        foreach ($this->history->versions($scope) as $version) {
            $changed = [];
            foreach ($version->zones as $zone) {
                $changed[$this->root($zone, $labels)] = true;
            }
            $versions[] = [
                'id' => $version->id,
                'publishedAt' => $version->publishedAt?->format(\DATE_ATOM),
                'author' => $version->author,
                'changes' => array_values(array_unique(array_intersect_key($labels, $changed))),
            ];
        }

        return $versions;
    }

    /** @return array<string, string> the name of each part of the shop, by zone, in the order they are listed */
    private function labels(SectionCatalog $catalog): array
    {
        $labels = $groups = [];
        foreach ($catalog->getPages() as $code => $page) {
            $labels[$page['hook']] = $page['label'];
            foreach ($catalog->getRoots($code) as $group => $root) {
                if (SectionCatalog::GROUP_TEMPLATE !== $group) {
                    $groups[$root['hook']] = $root['label'];
                }
            }
        }

        return array_map($this->translator->trans(...), $labels + $groups + [LayoutStorageInterface::THEME_ZONE => 'odiseo_theme_editor.ui.theme_settings']);
    }

    /**
     * The part a zone is in: itself, or the closest one above it. Empty for a page that is not
     * configured anymore.
     *
     * @param array<string, string> $labels
     */
    private function root(string $zone, array $labels): string
    {
        while ('' !== $zone && !isset($labels[$zone])) {
            $zone = substr($zone, 0, (int) strrpos($zone, '.'));
        }

        return $zone;
    }
}
