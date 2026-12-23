<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOrder;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
use Odiseo\SyliusThemeEditorPlugin\Preview\Marker;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the editor shows for a page: header, template and footer as trees of sections. Sections come
 * from code merged with the stored layout, in render order. A core section's children are the
 * hookables of its own hook; an added section's children are its blocks.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type Document from LayoutStorageInterface
 */
final class EditorStateBuilder
{
    public function __construct(
        private readonly CodeLayout $codeLayout,
        private readonly LayoutStorageInterface $storage,
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly Presets $presets,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param string|null $locale the language the texts of the shop are hinted in
     *
     * @return array<string, mixed>
     */
    public function build(LayoutScope $scope, string $pageCode, ?string $locale = null): array
    {
        $catalog = $this->catalogs->forScope($scope);
        $documents = $this->storage->working($scope);

        $groups = [];
        foreach ($catalog->getRoots($pageCode) as $code => $root) {
            $groups[] = [
                'code' => $code,
                'label' => $this->translator->trans($root['label']),
                'hook' => $root['hook'],
                'nodes' => $this->nodes($catalog, $documents, $root['hook'], 1, $locale),
            ];
        }

        return $this->status($scope, $pageCode, $documents) + [
            'groups' => $groups,
            'sectionTypes' => (object) $this->sectionTypes($catalog),
            'blockTypes' => (object) $this->blockTypes($catalog),
            'sources' => $this->sources($catalog, $pageCode),
            'theme' => $this->theme($catalog, $documents),
        ];
    }

    /**
     * What tells an open editor that something changed.
     *
     * @return array{hasDraft: bool, revisions: array<string, string>, assistant: array{changedAt: string, editedSince: bool, revision: string}|null}
     */
    public function revisions(LayoutScope $scope, string $pageCode): array
    {
        return $this->status($scope, $pageCode, $this->storage->working($scope));
    }

    /**
     * @param array<string, Document> $documents the ones on screen: read again, their revisions could be of something newer
     *
     * @return array{hasDraft: bool, revisions: array<string, string>, assistant: array{changedAt: string, editedSince: bool, revision: string}|null}
     */
    private function status(LayoutScope $scope, string $pageCode, array $documents): array
    {
        $zones = [LayoutStorageInterface::THEME_ZONE];
        foreach ($this->catalogs->forScope($scope)->getRoots($pageCode) as $root) {
            $zones = [...$zones, ...$this->hooks($root['hook'], 1)];
        }
        $revisions = [];
        foreach ($zones as $zone) {
            $revisions[$zone] = DocumentRevision::of($documents[$zone] ?? []);
        }

        return [
            // The draft belongs to the whole theme: other pages may hold unpublished changes too.
            'hasDraft' => $this->storage->hasDraft($scope),
            'revisions' => $revisions,
            'assistant' => $this->assistant($scope),
        ];
    }

    /** @return array{changedAt: string, editedSince: bool, revision: string}|null what an assistant did to the draft, when it can be undone */
    public function assistant(LayoutScope $scope): ?array
    {
        $run = $this->storage->assistantRun($scope);

        return null === $run ? null : ['changedAt' => $run->changedAt->format(\DATE_ATOM), 'editedSince' => $run->editedSince, 'revision' => $run->revision];
    }

    /** @return list<string> a hook and the ones of its sections, as deep as the editor goes */
    private function hooks(string $hook, int $depth): array
    {
        $hooks = [$hook];
        foreach ($depth < SectionCatalog::MAX_DEPTH ? $this->codeLayout->names($hook) : [] as $name) {
            if ([] !== $this->codeLayout->hookables($hook . '.' . $name)) {
                $hooks = [...$hooks, ...$this->hooks($hook . '.' . $name, $depth + 1)];
            }
        }

        return $hooks;
    }

    /**
     * @param array<string, Document> $documents
     *
     * @return list<array<string, mixed>>
     */
    private function nodes(SectionCatalog $catalog, array $documents, string $hook, int $depth, ?string $locale): array
    {
        $layout = ZoneLayout::fromDocument($documents[$hook] ?? []);

        $code = $nodes = [];
        foreach ($this->codeLayout->hookables($hook) as $hookable) {
            $code[] = $hookable->name;
            $nodes[$hookable->name] = $this->coreNode($catalog, $documents, $hook, $hookable, $layout->sections[$hookable->name] ?? null, $depth, $locale);
        }
        foreach ($layout->added() as $name) {
            $node = isset($nodes[$name]) ? null : $this->addedNode($catalog, $hook, $layout->sections[$name]);
            if (null !== $node) {
                $nodes[$name] = $node;
            }
        }

        $order = SectionOrder::merge($code, $layout->order, array_values(array_diff(array_map('strval', array_keys($nodes)), $code)));

        return array_map(static fn (string $name): array => $nodes[$name], $order);
    }

    /**
     * @param array<string, Document> $documents
     *
     * @return array<string, mixed>
     */
    private function coreNode(SectionCatalog $catalog, array $documents, string $hook, AbstractHookable $hookable, ?SectionOverride $override, int $depth, ?string $locale): array
    {
        $name = $hookable->name;
        $fields = $catalog->getFields($hook, $name, null);
        $childHook = $hook . '.' . $name;
        $hasChildren = $depth < SectionCatalog::MAX_DEPTH && [] !== $this->codeLayout->hookables($childHook);

        return [
            'key' => Marker::nodeKey($hook, $name),
            'hook' => $hook,
            'id' => $name,
            'kind' => 'core',
            'type' => null,
            'label' => $this->translator->trans($catalog->getLabel($hook, $name, null)),
            'name' => $override?->label,
            'icon' => $catalog->getIcon($hook, $name, null),
            'visible' => true !== $override?->disabled,
            'fields' => $this->describe($fields),
            // Objects, not arrays: an empty PHP array reaches JS as [] and drops the keys set on it.
            'values' => (object) $this->values($fields, $override),
            'translations' => $this->translations($fields, $override->translations ?? []),
            'defaults' => (object) $this->codeDefaults($fields, $hookable, $locale),
            'childHook' => $hasChildren ? $childHook : null,
            'accepts' => $hasChildren && $catalog->acceptsSections($hook, $name),
            'children' => $hasChildren ? $this->nodes($catalog, $documents, $childHook, $depth + 1, $locale) : [],
        ];
    }

    /** @return array<string, mixed>|null null when its type is not registered anymore */
    private function addedNode(SectionCatalog $catalog, string $hook, SectionOverride $override): ?array
    {
        $type = $catalog->getSectionType((string) $override->type);
        if (null === $type) {
            return null;
        }
        $key = Marker::nodeKey($hook, $override->name);

        return [
            'key' => $key,
            'hook' => $hook,
            'id' => $override->name,
            'kind' => 'custom',
            'type' => $override->type,
            'label' => $this->translator->trans($type['label']),
            'name' => $override->label,
            'icon' => $type['icon'],
            'visible' => !$override->disabled,
            'fields' => $this->describe($type['fields']),
            'values' => (object) $this->values($type['fields'], $override),
            'translations' => $this->translations($type['fields'], $override->translations),
            'defaults' => new \stdClass(),
            'childHook' => null,
            'accepts' => false,
            'children' => $this->blocks($catalog, $key, $override->blocks, $catalog->getSectionBlocks((string) $override->type)),
        ];
    }

    /**
     * @param list<Block> $blocks
     * @param list<string> $allowed
     *
     * @return list<array<string, mixed>>
     */
    private function blocks(SectionCatalog $catalog, string $sectionKey, array $blocks, array $allowed): array
    {
        $nodes = [];
        foreach ($blocks as $block) {
            $type = in_array($block->type, $allowed, true) ? $catalog->getBlockType($block->type) : null;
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
                'translations' => $this->translations($type['fields'], $block->translations),
                'defaults' => new \stdClass(),
                'bindings' => (object) $block->bindings,
                'children' => $this->blocks($catalog, $sectionKey, $block->children, $catalog->getBlockChildren($block->type)),
            ];
        }

        return $nodes;
    }

    /** @return array<string, array<string, mixed>> */
    private function sectionTypes(SectionCatalog $catalog): array
    {
        $types = [];
        foreach ($catalog->getSectionTypes() as $code => $type) {
            $types[$code] = [
                'label' => $this->translator->trans($type['label']),
                'category' => $this->translator->trans($type['category']),
                'icon' => $type['icon'],
                'root' => $type['root'],
                'nested' => $type['nested'],
                'fields' => $this->describe($type['fields']),
                'defaults' => (object) $this->presets->defaults($type['fields']),
                'blocks' => $catalog->getSectionBlocks($code),
                'presetBlocks' => $this->presetBlocks($this->presets->sectionBlocks($catalog, $code)),
            ];
        }

        return $types;
    }

    /** @return array<string, array<string, mixed>> */
    private function blockTypes(SectionCatalog $catalog): array
    {
        $types = [];
        foreach ($catalog->getBlockTypes() as $code => $type) {
            $types[$code] = [
                'label' => $this->translator->trans($type['label']),
                'category' => $this->translator->trans($type['category']),
                'icon' => $type['icon'],
                'fields' => $this->describe($type['fields']),
                'defaults' => (object) $this->presets->defaults($type['fields']),
                'blocks' => $catalog->getBlockChildren($code),
                'presetBlocks' => $this->presetBlocks($this->presets->blockChildren($catalog, $code)),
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
    private function sources(SectionCatalog $catalog, string $pageCode): array
    {
        $sources = [];
        foreach ($catalog->getPageSources($pageCode) as $code => $source) {
            $fields = [];
            foreach ($source['fields'] as $name => $field) {
                $fields[] = ['name' => $code . '.' . $name, 'label' => $this->translator->trans($field['label']), 'type' => $field['type']];
            }
            $sources[] = ['code' => $code, 'label' => $this->translator->trans($source['label']), 'fields' => $fields];
        }

        return $sources;
    }

    /**
     * @param array<string, Document> $documents
     *
     * @return array<string, mixed>
     */
    private function theme(SectionCatalog $catalog, array $documents): array
    {
        /** @var array<string, mixed> $settings */
        $settings = $documents[LayoutStorageInterface::THEME_ZONE]['settings'] ?? [];

        $groups = [];
        foreach ($catalog->getThemeSettings() as $code => $group) {
            $groups[] = ['code' => $code, 'label' => $this->translator->trans($group['label']), 'styled' => $group['styled'], 'fields' => $this->describe($group['fields'])];
        }

        $schemes = [];
        foreach ($catalog->getColorSchemes() as $code => $scheme) {
            $fields = [];
            foreach (SectionCatalog::SCHEME_ROLES as $role) {
                $name = SectionCatalog::schemeField($code, $role);
                $fields[] = ['name' => $name, 'role' => $role, 'label' => $this->translator->trans('odiseo_theme_editor.theme.' . $role), 'type' => 'color'];
            }
            $schemes[] = ['code' => $code, 'label' => $this->translator->trans($scheme['label']), 'colors' => $scheme['colors'], 'fields' => $fields];
        }

        $presets = [];
        foreach ($catalog->getThemePresets() as $code => $preset) {
            $presets[] = ['code' => $code, 'label' => $this->translator->trans($preset['label']), 'values' => (object) $preset['values']];
        }

        return ['groups' => $groups, 'schemes' => $schemes, 'presets' => $presets, 'values' => (object) array_intersect_key($settings, $catalog->getThemeFields())];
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
            $described[] = ['name' => $name, 'translatable' => SectionCatalog::isTranslatable($field)] + array_intersect_key($field, array_flip(['label', 'type', 'min', 'max', 'step', 'unit', 'options']));
        }

        return $described;
    }

    /**
     * @param array<string, Field> $fields
     *
     * @return array<string, mixed> what the merchant set, wherever each field goes
     */
    private function values(array $fields, ?SectionOverride $override): array
    {
        $values = [];
        foreach ($fields as $name => $field) {
            $source = SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS) ? $override?->props : $override?->settings;
            if (array_key_exists($name, $source ?? [])) {
                $values[$name] = $source[$name];
            }
        }

        return $values;
    }

    /**
     * @param array<string, Field> $fields
     * @param array<string, array<string, mixed>> $translations
     *
     * @return object the fields each language says something of, by locale
     */
    private function translations(array $fields, array $translations): object
    {
        return (object) array_map(static fn (array $values): object => (object) array_intersect_key($values, $fields), $translations);
    }

    /**
     * What a core section shows when the merchant leaves a field empty.
     *
     * @param array<string, Field> $fields
     *
     * @return array<string, mixed>
     */
    private function codeDefaults(array $fields, AbstractHookable $hookable, ?string $locale): array
    {
        $defaults = [];
        foreach ($fields as $name => $field) {
            $source = SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS)
                ? ($hookable instanceof HookableComponent ? $hookable->props : [])
                : $hookable->configuration;
            $value = $source[$name] ?? null;
            $defaults[$name] = is_string($value) ? $this->translator->trans($value, locale: $locale) : $value;
        }

        return $defaults;
    }
}
