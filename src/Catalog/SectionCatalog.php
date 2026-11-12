<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Catalog;

/**
 * What the editor knows about pages, groups, sections, blocks and theme settings, from the bundle configuration.
 * Labels are returned as configured: translation keys or plain text.
 *
 * @phpstan-type Field array{label: string, type: string, default?: mixed, target?: string, min?: int, max?: int, step?: int, unit?: string, options?: array<string, string>}
 * @phpstan-type Page array{label: string, icon: string, hook: string, route: string, resource: string|null}
 * @phpstan-type BlockType array{label: string, icon: string, template: string, fields: array<string, Field>}
 * @phpstan-type SectionType array{label: string, category: string, icon: string, template: string|null, component: string|null, props: array<string, mixed>, root: bool, nested: bool, fields: array<string, Field>, blocks: list<string>, preset_blocks: list<array{type: string, values?: array<string, mixed>}>}
 */
final class SectionCatalog
{
    public const TARGET_SETTINGS = 'settings';

    public const TARGET_PROPS = 'props';

    public const GROUP_TEMPLATE = 'template';

    /** How deep the editor goes below a root hook: sections, their children and their grandchildren. */
    public const MAX_DEPTH = 3;

    /**
     * @param array<string, array{label: string, hook: string}> $groups
     * @param array<string, Page> $pages
     * @param array<string, BlockType> $blockTypes
     * @param array<string, SectionType> $sectionTypes
     * @param array<string, array<string, array{label: string, icon: string|null, accepts_sections: bool, fields: array<string, Field>}>> $coreSections
     * @param array<string, array{label: string, fields: array<string, Field>}> $themeSettings
     */
    public function __construct(
        private readonly array $groups,
        private readonly array $pages,
        private readonly array $blockTypes,
        private readonly array $sectionTypes,
        private readonly array $coreSections,
        private readonly array $themeSettings,
    ) {
    }

    /** @return array<string, Page> */
    public function getPages(): array
    {
        return $this->pages;
    }

    /** @return Page|null */
    public function getPage(string $code): ?array
    {
        return $this->pages[$code] ?? null;
    }

    /**
     * Hooks edited together with a page, in render order: header, the page template, footer.
     *
     * @return array<string, array{label: string, hook: string}> indexed by group code
     */
    public function getRoots(string $pageCode): array
    {
        $page = $this->pages[$pageCode] ?? null;
        if (null === $page) {
            return [];
        }

        $roots = [];
        if (isset($this->groups['header'])) {
            $roots['header'] = $this->groups['header'];
        }
        $roots[self::GROUP_TEMPLATE] = ['label' => 'odiseo_theme_editor.group.template', 'hook' => $page['hook']];
        if (isset($this->groups['footer'])) {
            $roots['footer'] = $this->groups['footer'];
        }

        return $roots;
    }

    public function isRootHook(string $hook): bool
    {
        foreach ($this->groups as $group) {
            if ($group['hook'] === $hook) {
                return true;
            }
        }
        foreach ($this->pages as $page) {
            if ($page['hook'] === $hook) {
                return true;
            }
        }

        return false;
    }

    /** 1 for a root hook, 2 for the hook of one of its sections and so on; null when the editor does not reach it. */
    public function depthOf(string $hook): ?int
    {
        for ($depth = 1; $depth <= self::MAX_DEPTH; ++$depth) {
            if ($this->isRootHook($hook)) {
                return $depth;
            }

            $position = strrpos($hook, '.');
            if (false === $position) {
                return null;
            }
            $hook = substr($hook, 0, $position);
        }

        return null;
    }

    /** Whether the merchant can add sections among the children of a core section. */
    public function acceptsSections(string $hook, string $name): bool
    {
        return $this->coreSections[$hook][$name]['accepts_sections'] ?? false;
    }

    /** @return array<string, SectionType> */
    public function getSectionTypes(): array
    {
        return $this->sectionTypes;
    }

    /** @return SectionType|null */
    public function getSectionType(string $type): ?array
    {
        return $this->sectionTypes[$type] ?? null;
    }

    /** @return array<string, BlockType> */
    public function getBlockTypes(): array
    {
        return $this->blockTypes;
    }

    /** @return BlockType|null */
    public function getBlockType(string $type): ?array
    {
        return $this->blockTypes[$type] ?? null;
    }

    public function getLabel(string $hook, string $name, ?string $type): string
    {
        if (null !== $type) {
            return $this->sectionTypes[$type]['label'] ?? $type;
        }

        return $this->coreSections[$hook][$name]['label'] ?? ucfirst(str_replace('_', ' ', $name));
    }

    public function getIcon(string $hook, string $name, ?string $type): ?string
    {
        if (null !== $type) {
            return $this->sectionTypes[$type]['icon'] ?? null;
        }

        return $this->coreSections[$hook][$name]['icon'] ?? null;
    }

    /**
     * Fields of added sections go to the configuration unless they say otherwise; core ones always say where.
     *
     * @return array<string, Field>
     */
    public function getFields(string $hook, string $name, ?string $type): array
    {
        if (null !== $type) {
            return $this->sectionTypes[$type]['fields'] ?? [];
        }

        return $this->coreSections[$hook][$name]['fields'] ?? [];
    }

    /** @return array<string, array{label: string, fields: array<string, Field>}> */
    public function getThemeSettings(): array
    {
        return $this->themeSettings;
    }

    /** @return array<string, Field> every theme field, without the grouping */
    public function getThemeFields(): array
    {
        $fields = [];
        foreach ($this->themeSettings as $group) {
            $fields += $group['fields'];
        }

        return $fields;
    }

    /** @return list<string> icons the editor needs to render */
    public function getIcons(): array
    {
        $icons = [];
        foreach ([$this->pages, $this->blockTypes, $this->sectionTypes, ...array_values($this->coreSections)] as $items) {
            foreach ($items as $item) {
                if (is_string($item['icon'] ?? null)) {
                    $icons[] = $item['icon'];
                }
            }
        }

        return array_values(array_unique($icons));
    }
}
