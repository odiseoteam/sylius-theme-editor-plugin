<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\DbalLayoutProvider;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutRepository;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStage;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Preview\Marker;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the editor shows for a page: header, template and footer as trees of sections. Sections come
 * from code merged with the stored layout (the draft when there is one), in render order. A core
 * section's children are the hookables of its own hook; an added section's children are its blocks.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type Row from LayoutRepository
 */
final class EditorStateBuilder
{
    /** @var array<string, list<Row>> */
    private array $draft = [];

    /** @var array<string, list<Row>> */
    private array $live = [];

    public function __construct(
        private readonly CodeLayout $codeLayout,
        private readonly LayoutRepository $repository,
        private readonly SectionCatalog $catalog,
        private readonly Presets $presets,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(string $pageCode): array
    {
        $rows = $this->repository->all();
        $this->draft = $rows[LayoutStage::DRAFT] ?? [];
        $this->live = $rows[LayoutStage::LIVE] ?? [];

        $groups = [];
        foreach ($this->catalog->getRoots($pageCode) as $code => $root) {
            $groups[] = ['code' => $code, 'label' => $this->translator->trans($root['label']), 'hook' => $root['hook'], 'nodes' => $this->nodes($root['hook'], 1)];
        }

        return [
            // The draft belongs to the whole theme: other pages may hold unpublished changes too.
            'hasDraft' => [] !== $this->draft,
            'groups' => $groups,
            'sectionTypes' => (object) $this->sectionTypes(),
            'blockTypes' => (object) $this->blockTypes(),
            'sources' => $this->sources($pageCode),
            'theme' => $this->theme(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function nodes(string $hook, int $depth): array
    {
        $rows = [];
        foreach ($this->draft[$hook] ?? $this->live[$hook] ?? [] as $row) {
            $rows[$row['name']] = $row;
        }

        $items = [];
        foreach ($this->codeLayout->hookables($hook) as $hookable) {
            $row = $rows[$hookable->name] ?? null;
            unset($rows[$hookable->name]);
            $fields = $this->catalog->getFields($hook, $hookable->name, null);

            $childHook = $hook . '.' . $hookable->name;
            $hasChildren = $depth < SectionCatalog::MAX_DEPTH && [] !== $this->codeLayout->hookables($childHook);

            $items[] = ['priority' => $row['priority'] ?? $hookable->priority(), 'node' => [
                'key' => Marker::nodeKey($hook, $hookable->name),
                'hook' => $hook,
                'id' => $hookable->name,
                'kind' => 'core',
                'type' => null,
                'label' => $this->translator->trans($this->catalog->getLabel($hook, $hookable->name, null)),
                'name' => $this->name($row),
                'icon' => $this->catalog->getIcon($hook, $hookable->name, null),
                'visible' => !($row['disabled'] ?? false),
                'fields' => $this->describe($fields),
                // Objects, not arrays: an empty PHP array reaches JS as [] and drops the keys set on it.
                'values' => (object) $this->values($fields, $row),
                'defaults' => (object) $this->codeDefaults($fields, $hookable),
                'childHook' => $hasChildren ? $childHook : null,
                'accepts' => $hasChildren && $this->catalog->acceptsSections($hook, $hookable->name),
                'children' => $hasChildren ? $this->nodes($childHook, $depth + 1) : [],
            ]];
        }

        foreach ($rows as $row) {
            $type = null === $row['type'] ? null : $this->catalog->getSectionType($row['type']);
            if (null === $type) {
                continue;
            }

            $items[] = ['priority' => $row['priority'] ?? 0, 'node' => [
                'key' => Marker::nodeKey($hook, $row['name']),
                'hook' => $hook,
                'id' => $row['name'],
                'kind' => 'custom',
                'type' => $row['type'],
                'label' => $this->translator->trans($type['label']),
                'name' => $this->name($row),
                'icon' => $type['icon'],
                'visible' => !$row['disabled'],
                'fields' => $this->describe($type['fields']),
                'values' => (object) $this->values($type['fields'], $row),
                'defaults' => new \stdClass(),
                'childHook' => null,
                'accepts' => false,
                'children' => $this->blocks(Marker::nodeKey($hook, $row['name']), $row['blocks'], $this->catalog->getSectionBlocks($row['type'])),
            ]];
        }

        usort($items, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);

        return array_column($items, 'node');
    }

    /**
     * @param list<Block> $blocks
     * @param list<string> $allowed
     *
     * @return list<array<string, mixed>>
     */
    private function blocks(string $sectionKey, array $blocks, array $allowed): array
    {
        $nodes = [];
        foreach ($blocks as $block) {
            $type = in_array($block->type, $allowed, true) ? $this->catalog->getBlockType($block->type) : null;
            if (null === $type) {
                continue;
            }

            $nodes[] = [
                'key' => $sectionKey . '|' . $block->id,
                'id' => $block->id,
                'kind' => 'block',
                'type' => $block->type,
                'label' => $this->translator->trans($type['label']),
                'name' => $block->label,
                'icon' => $type['icon'],
                'visible' => !$block->disabled,
                'fields' => $this->describe($type['fields']),
                'values' => (object) array_intersect_key($block->settings, $type['fields']),
                'defaults' => new \stdClass(),
                'bindings' => (object) $block->bindings,
                'children' => $this->blocks($sectionKey, $block->children, $this->catalog->getBlockChildren($block->type)),
            ];
        }

        return $nodes;
    }

    /** @param Row|null $row */
    private function name(?array $row): ?string
    {
        $name = $row['settings'][SectionOverride::LABEL_KEY] ?? null;

        return is_string($name) ? $name : null;
    }

    /** @return array<string, array<string, mixed>> */
    private function sectionTypes(): array
    {
        $types = [];
        foreach ($this->catalog->getSectionTypes() as $code => $type) {
            $types[$code] = [
                'label' => $this->translator->trans($type['label']),
                'category' => $this->translator->trans($type['category']),
                'icon' => $type['icon'],
                'root' => $type['root'],
                'nested' => $type['nested'],
                'fields' => $this->describe($type['fields']),
                'defaults' => (object) $this->presets->defaults($type['fields']),
                'blocks' => $this->catalog->getSectionBlocks($code),
                'presetBlocks' => $this->presetBlocks($this->presets->sectionBlocks($code)),
            ];
        }

        return $types;
    }

    /** @return array<string, array<string, mixed>> */
    private function blockTypes(): array
    {
        $types = [];
        foreach ($this->catalog->getBlockTypes() as $code => $type) {
            $types[$code] = [
                'label' => $this->translator->trans($type['label']),
                'category' => $this->translator->trans($type['category']),
                'icon' => $type['icon'],
                'fields' => $this->describe($type['fields']),
                'defaults' => (object) $this->presets->defaults($type['fields']),
                'blocks' => $this->catalog->getBlockChildren($code),
                'presetBlocks' => $this->presetBlocks($this->presets->blockChildren($code)),
            ];
        }

        return $types;
    }

    /**
     * @param list<Block> $blocks
     *
     * @return list<array<string, mixed>>
     */
    private function presetBlocks(array $blocks): array
    {
        return array_map(fn (Block $block): array => [
            'type' => $block->type,
            'values' => (object) $block->settings,
            'blocks' => $this->presetBlocks($block->children),
        ], $blocks);
    }

    /** @return list<array<string, mixed>> the data a field of this page can be connected to */
    private function sources(string $pageCode): array
    {
        $sources = [];
        foreach ($this->catalog->getPageSources($pageCode) as $code => $source) {
            $fields = [];
            foreach ($source['fields'] as $name => $field) {
                $fields[] = ['name' => $code . '.' . $name, 'label' => $this->translator->trans($field['label']), 'type' => $field['type']];
            }
            $sources[] = ['code' => $code, 'label' => $this->translator->trans($source['label']), 'fields' => $fields];
        }

        return $sources;
    }

    /** @return array<string, mixed> */
    private function theme(): array
    {
        $row = ($this->draft[DbalLayoutProvider::THEME_HOOK] ?? $this->live[DbalLayoutProvider::THEME_HOOK] ?? [])[0] ?? null;

        $groups = [];
        foreach ($this->catalog->getThemeSettings() as $code => $group) {
            $groups[] = ['code' => $code, 'label' => $this->translator->trans($group['label']), 'fields' => $this->describe($group['fields'])];
        }

        return [
            'groups' => $groups,
            'values' => (object) array_intersect_key($row['settings'] ?? [], $this->catalog->getThemeFields()),
        ];
    }

    /**
     * @param array<string, Field> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function describe(array $fields): array
    {
        $described = [];
        foreach ($fields as $name => $field) {
            $field['label'] = $this->translator->trans($field['label']);
            if (isset($field['options'])) {
                $field['options'] = array_map(fn (string $label): string => $this->translator->trans($label), $field['options']);
            }
            $described[] = ['name' => $name] + array_intersect_key($field, array_flip(['label', 'type', 'min', 'max', 'step', 'unit', 'options']));
        }

        return $described;
    }

    /**
     * @param array<string, Field> $fields
     * @param Row|null $row
     *
     * @return array<string, mixed>
     */
    private function values(array $fields, ?array $row): array
    {
        $values = [];
        foreach ($fields as $name => $field) {
            $source = SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS) ? ($row['props'] ?? []) : ($row['settings'] ?? []);
            if (array_key_exists($name, $source)) {
                $values[$name] = $source[$name];
            }
        }

        return $values;
    }

    /**
     * What a core section shows when the merchant leaves a field empty.
     *
     * @param array<string, Field> $fields
     *
     * @return array<string, mixed>
     */
    private function codeDefaults(array $fields, AbstractHookable $hookable): array
    {
        $defaults = [];
        foreach ($fields as $name => $field) {
            $source = SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS)
                ? ($hookable instanceof HookableComponent ? $hookable->props : [])
                : $hookable->configuration;
            $value = $source[$name] ?? null;
            $defaults[$name] = is_string($value) ? $this->translator->trans($value) : $value;
        }

        return $defaults;
    }
}
