<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Catalog;

/**
 * What the editor knows about pages, groups, sections, blocks and theme settings, from the bundle configuration.
 * Labels are returned as configured: translation keys or plain text.
 *
 * @phpstan-type Field array{label: string, type: string, default?: mixed, target?: string, min?: int, max?: int, step?: int, unit?: string, options?: array<string, string>, translatable?: bool}
 * @phpstan-type Page array{label: string, icon: string, hook: string, route: string, resource: string|null}
 * @phpstan-type BlockType array{label: string, category: string, icon: string, template: string, fields: array<string, Field>, blocks: list<string>, child_only: bool, preset_blocks: array<mixed>}
 * @phpstan-type SectionType array{label: string, category: string, icon: string, template: string|null, component: string|null, props: array<string, mixed>, root: bool, nested: bool, fields: array<string, Field>, blocks: list<string>, preset_blocks: array<mixed>}
 * @phpstan-type Source array{label: string, fields: array<string, array{label: string, type: string, path: string}>}
 * @phpstan-type ColorScheme array{label: string, colors: array{background: string, text: string, primary: string}}
 * @phpstan-type Font array{label: string, family: string|null, weights: string|null, files: array<string, string>}
 * @phpstan-type ThemePreset array{label: string, schemes: array<string, array<string, string>>, settings: array<string, mixed>}
 */
final class SectionCatalog
{
    public const TARGET_SETTINGS = 'settings';

    public const TARGET_PROPS = 'props';

    public const GROUP_TEMPLATE = 'template';

    /** The scheme of the page itself: its colors are stored under the keys they always had. */
    public const DEFAULT_SCHEME = 'default';

    public const SCHEME_ROLES = ['background', 'text', 'primary'];

    /** How deep the editor goes below a root hook: sections, their children and their grandchildren. */
    public const MAX_DEPTH = 3;

    /** How deep blocks nest inside an added section. */
    public const MAX_BLOCK_DEPTH = 4;

    private const ANY_BLOCK = '*';

    /** Content. The other types are design, the same in every language unless the field says otherwise. */
    private const TRANSLATABLE_TYPES = ['text', 'textarea', 'richtext', 'image', 'link', 'url'];

    /**
     * @param array<string, array{label: string, hook: string}> $groups
     * @param array<string, Page> $pages
     * @param array<string, BlockType> $blockTypes
     * @param array<string, SectionType> $sectionTypes
     * @param array<string, array<string, array{label: string, icon: string|null, accepts_sections: bool, fields: array<string, Field>}>> $coreSections
     * @param array<string, Source> $sources
     * @param array<string, array{label: string, fields: array<string, Field>, styled?: bool}> $themeSettings
     * @param array<string, ColorScheme> $colorSchemes
     * @param array<string, Font> $fonts
     * @param array<string, ThemePreset> $themePresets
     */
    public function __construct(
        private readonly array $groups,
        private readonly array $pages,
        private readonly array $blockTypes,
        private readonly array $sectionTypes,
        private readonly array $coreSections,
        private readonly array $sources,
        private readonly array $themeSettings,
        private readonly array $colorSchemes = [],
        private readonly array $fonts = [],
        private readonly array $themePresets = [],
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

    /** Whether the hook is the header or the footer, or a hook below them. */
    public function isGroupHook(string $hook): bool
    {
        foreach ($this->groups as $group) {
            if ($group['hook'] === $hook || str_starts_with($hook, $group['hook'] . '.')) {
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

    /** @return list<string> block types an added section accepts */
    public function getSectionBlocks(string $sectionType): array
    {
        return $this->expandBlocks($this->sectionTypes[$sectionType]['blocks'] ?? []);
    }

    /** @return list<string> block types a container block accepts */
    public function getBlockChildren(string $blockType): array
    {
        return $this->expandBlocks($this->blockTypes[$blockType]['blocks'] ?? []);
    }

    /** @return array<string, Source> the dynamic sources a page offers */
    public function getPageSources(string $pageCode): array
    {
        $resource = $this->pages[$pageCode]['resource'] ?? null;

        return null !== $resource && isset($this->sources[$resource]) ? [$resource => $this->sources[$resource]] : [];
    }

    /** @return array{label: string, type: string, path: string}|null the field behind "source.field" */
    public function getSourceField(string $binding): ?array
    {
        [$source, $field] = explode('.', $binding, 2) + [1 => ''];

        return $this->sources[$source]['fields'][$field] ?? null;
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

    /** @return array<string, array{label: string, fields: array<string, Field>, styled: bool}> */
    public function getThemeSettings(): array
    {
        return array_map(static fn (array $group): array => $group + ['styled' => true], $this->themeSettings);
    }

    /** @return array<string, Field> every theme field, without the grouping, the colors of the schemes included */
    public function getThemeFields(): array
    {
        $fields = [];
        foreach ($this->themeSettings as $group) {
            $fields += $group['fields'];
        }
        foreach (array_keys($this->colorSchemes) as $scheme) {
            foreach (self::SCHEME_ROLES as $role) {
                $fields[self::schemeField($scheme, $role)] = ['label' => 'odiseo_theme_editor.theme.' . $role, 'type' => 'color'];
            }
        }

        return $fields;
    }

    /** @return array<string, ColorScheme> */
    public function getColorSchemes(): array
    {
        return $this->colorSchemes;
    }

    /**
     * The one-click styles, as the theme settings each one sets.
     *
     * @return array<string, array{label: string, values: array<string, mixed>}>
     */
    public function getThemePresets(): array
    {
        $presets = [];
        foreach ($this->themePresets as $code => $preset) {
            $values = [];
            foreach ($preset['schemes'] as $scheme => $colors) {
                foreach (self::SCHEME_ROLES as $role) {
                    if (isset($colors[$role])) {
                        $values[self::schemeField($scheme, $role)] = $colors[$role];
                    }
                }
            }
            $presets[$code] = ['label' => $preset['label'], 'values' => $values + $preset['settings']];
        }

        return $presets;
    }

    /** @return array<string, Font> */
    public function getFonts(): array
    {
        return $this->fonts;
    }

    /**
     * Whether a field can have a value per language.
     *
     * @param Field $field
     */
    public static function isTranslatable(array $field): bool
    {
        return 'header' !== $field['type'] && ($field['translatable'] ?? in_array($field['type'], self::TRANSLATABLE_TYPES, true));
    }

    /** The theme setting that holds one color of a scheme. */
    public static function schemeField(string $scheme, string $role): string
    {
        return self::DEFAULT_SCHEME === $scheme ? $role : sprintf('scheme_%s_%s', $scheme, $role);
    }

    /**
     * @param list<string> $declared
     *
     * @return list<string>
     */
    private function expandBlocks(array $declared): array
    {
        $types = [];
        foreach ($declared as $type) {
            if (self::ANY_BLOCK !== $type) {
                $types[] = $type;

                continue;
            }
            foreach ($this->blockTypes as $code => $definition) {
                if (!$definition['child_only']) {
                    $types[] = $code;
                }
            }
        }

        return array_values(array_unique(array_filter($types, fn (string $type): bool => isset($this->blockTypes[$type]))));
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
