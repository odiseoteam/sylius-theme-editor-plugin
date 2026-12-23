<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;

/**
 * Turns what the editor sends into documents to store. Only zones of the page, known sections and
 * declared fields get through, and only what differs from the code is kept.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type Document from LayoutStorageInterface
 */
final class DraftNormalizer
{
    private const ID_PATTERN = '/^[a-z0-9_]{1,64}$/';

    private const MAX_ITEMS = 50;

    private const MAX_BLOCKS = 200;

    private const LABEL_LENGTH = 64;

    /** Field types a dynamic source can fill. */
    private const BINDABLE_TYPES = ['text', 'textarea', 'richtext'];

    public function __construct(
        private readonly CodeLayout $codeLayout,
        private readonly FieldCleaner $cleaner,
        private readonly UnavailableContent $unavailable,
    ) {
    }

    /**
     * @param array<mixed> $payload
     * @param array<string, Document> $stored what is being replaced, by zone
     * @param list<string> $locales the languages of the channel
     */
    public function normalize(SectionCatalog $catalog, string $pageCode, array $payload, array $stored, array $locales = []): EditorDraft
    {
        $zones = is_array($payload['zones'] ?? null) ? $payload['zones'] : [];
        $documents = [];
        foreach ($catalog->getRoots($pageCode) as $group => $root) {
            // Header and footer show on every page: only the template can use what this page offers.
            $sources = SectionCatalog::GROUP_TEMPLATE === $group ? array_keys($catalog->getPageSources($pageCode)) : [];
            $this->collect($catalog, $root['hook'], 1, 'root', $zones, $stored, $documents, $sources, $locales);
        }

        $revisions = [];
        foreach (array_keys($documents) as $zone) {
            $revisions[$zone] = $this->revision($zones[$zone] ?? null);
        }

        if (is_array($payload['theme'] ?? null)) {
            $values = $payload['theme']['values'] ?? null;
            [$settings] = $this->cleaner->split($catalog->getThemeFields(), is_array($values) ? $values : []);
            $before = $stored[LayoutStorageInterface::THEME_ZONE]['settings'] ?? null;
            $documents[LayoutStorageInterface::THEME_ZONE] = array_filter([
                'settings' => array_diff_key(is_array($before) ? $before : [], $catalog->getThemeFields()) + $settings,
            ]);
            $revisions[LayoutStorageInterface::THEME_ZONE] = $this->revision($payload['theme']);
        }

        return new EditorDraft($documents, $revisions);
    }

    private function revision(mixed $zone): string
    {
        return is_array($zone) && is_string($zone['revision'] ?? null) ? $zone['revision'] : '';
    }

    /**
     * Normalizes a hook and, through its core sections, the hooks below it.
     *
     * @param 'root'|'nested'|null $addable which section types the merchant may add to this hook
     * @param array<mixed> $zones
     * @param array<string, Document> $stored
     * @param array<string, Document> $documents
     * @param list<string> $sources
     * @param list<string> $locales
     */
    private function collect(SectionCatalog $catalog, string $hook, int $depth, ?string $addable, array $zones, array $stored, array &$documents, array $sources, array $locales): void
    {
        $names = $this->codeLayout->names($hook);
        if ([] === $names) {
            return;
        }

        $zone = $zones[$hook] ?? null;
        if (is_array($zone) && is_array($zone['sections'] ?? null)) {
            $layout = $this->normalizeZone($catalog, $hook, $zone['sections'], $addable, $sources, $locales);
            $documents[$hook] = $this->unavailable->keepIn($layout, ZoneLayout::fromDocument($stored[$hook] ?? []), $catalog, $hook, $names, $locales)->toDocument();
        }

        if ($depth >= SectionCatalog::MAX_DEPTH) {
            return;
        }
        foreach ($names as $name) {
            $this->collect($catalog, $hook . '.' . $name, $depth + 1, $catalog->acceptsSections($hook, $name) ? 'nested' : null, $zones, $stored, $documents, $sources, $locales);
        }
    }

    /**
     * @param array<mixed> $items every section of the hook, in order
     * @param 'root'|'nested'|null $addable
     * @param list<string> $sources
     * @param list<string> $locales
     */
    private function normalizeZone(SectionCatalog $catalog, string $hook, array $items, ?string $addable, array $sources, array $locales): ZoneLayout
    {
        $code = $this->codeLayout->names($hook);
        $sections = [];
        foreach (array_slice(array_values($items), 0, self::MAX_ITEMS) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $id = is_string($item['id'] ?? null) ? $item['id'] : '';
            $type = is_string($item['type'] ?? null) ? $item['type'] : null;
            if (1 !== preg_match(self::ID_PATTERN, $id) || isset($sections[$id]) || !$this->isKnown($catalog, $id, $type, $code, $addable)) {
                continue;
            }

            $fields = $catalog->getFields($hook, $id, $type);
            [$settings, $props] = $this->cleaner->split(
                $fields,
                is_array($item['values'] ?? null) ? $item['values'] : [],
            );
            $blockIds = [];

            $sections[$id] = new SectionOverride(
                $id,
                $type,
                false === ($item['visible'] ?? true),
                $settings,
                $props,
                $this->label($item['label'] ?? null),
                null === $type ? [] : $this->normalizeBlocks($catalog, $catalog->getSectionBlocks($type), $item['blocks'] ?? null, $blockIds, 1, $sources, $locales),
                $this->cleaner->translations($fields, $item['translations'] ?? null, $locales),
            );
        }

        // Numeric ids would be integer keys.
        $order = array_map('strval', array_keys($sections));

        return new ZoneLayout($order === array_values(array_intersect($code, $order)) ? [] : $order, $sections);
    }

    /**
     * @param list<string> $code
     * @param 'root'|'nested'|null $addable
     */
    private function isKnown(SectionCatalog $catalog, string $id, ?string $type, array $code, ?string $addable): bool
    {
        if (null === $type) {
            return in_array($id, $code, true);
        }

        $definition = null === $addable ? null : $catalog->getSectionType($type);

        return null !== $definition && $definition[$addable] && !in_array($id, $code, true);
    }

    /**
     * @param list<string> $allowed block types the parent accepts
     * @param array<string, true> $seen ids already used in the section
     * @param list<string> $sources
     * @param list<string> $locales
     *
     * @return list<Block>
     */
    private function normalizeBlocks(SectionCatalog $catalog, array $allowed, mixed $blocks, array &$seen, int $depth, array $sources, array $locales): array
    {
        if (!is_array($blocks) || $depth > SectionCatalog::MAX_BLOCK_DEPTH) {
            return [];
        }

        $result = [];
        foreach (array_slice(array_values($blocks), 0, self::MAX_ITEMS) as $block) {
            if (!is_array($block) || count($seen) >= self::MAX_BLOCKS) {
                continue;
            }

            $id = is_string($block['id'] ?? null) ? $block['id'] : '';
            $type = is_string($block['type'] ?? null) ? $block['type'] : '';
            $definition = in_array($type, $allowed, true) ? $catalog->getBlockType($type) : null;
            if (1 !== preg_match(self::ID_PATTERN, $id) || isset($seen[$id]) || null === $definition) {
                continue;
            }
            $seen[$id] = true;

            [$settings] = $this->cleaner->split($definition['fields'], is_array($block['values'] ?? null) ? $block['values'] : []);
            $result[] = new Block(
                $id,
                $type,
                false === ($block['visible'] ?? true),
                $settings,
                $this->label($block['label'] ?? null),
                $this->bindings($catalog, $definition['fields'], $block['bindings'] ?? null, $sources),
                $this->normalizeBlocks($catalog, $catalog->getBlockChildren($type), $block['blocks'] ?? null, $seen, $depth + 1, $sources, $locales),
                $this->cleaner->translations($definition['fields'], $block['translations'] ?? null, $locales),
            );
        }

        return $result;
    }

    private function label(mixed $label): ?string
    {
        $label = is_string($label) ? trim(mb_substr(strip_tags($label), 0, self::LABEL_LENGTH)) : '';

        return '' === $label ? null : $label;
    }

    /**
     * @param array<string, Field> $fields
     * @param list<string> $sources
     *
     * @return array<string, string>
     */
    private function bindings(SectionCatalog $catalog, array $fields, mixed $bindings, array $sources): array
    {
        $result = [];
        foreach (is_array($bindings) ? $bindings : [] as $name => $binding) {
            if (!is_string($name) || !is_string($binding) || !isset($fields[$name]) || !in_array($fields[$name]['type'], self::BINDABLE_TYPES, true)) {
                continue;
            }
            if (in_array(explode('.', $binding)[0], $sources, true) && null !== $catalog->getSourceField($binding)) {
                $result[$name] = $binding;
            }
        }

        return $result;
    }
}
