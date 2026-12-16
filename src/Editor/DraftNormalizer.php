<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\DbalLayoutProvider;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutRepository;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;

/**
 * Turns what the editor sends into layout rows. Only hooks of the page, known sections and declared
 * fields get through; the list order becomes the priority.
 *
 * @phpstan-import-type Row from LayoutRepository
 * @phpstan-import-type Field from SectionCatalog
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
        private readonly SectionCatalog $catalog,
        private readonly FieldCleaner $cleaner,
    ) {
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array<string, list<Row>> rows by hook; theme settings under the pseudo hook
     */
    public function normalize(string $pageCode, array $payload): array
    {
        $hooks = is_array($payload['hooks'] ?? null) ? $payload['hooks'] : [];
        $result = [];

        foreach ($this->catalog->getRoots($pageCode) as $group => $root) {
            // Header and footer show on every page: only the template can use what this page offers.
            $sources = SectionCatalog::GROUP_TEMPLATE === $group ? array_keys($this->catalog->getPageSources($pageCode)) : [];
            $this->collect($root['hook'], 1, 'root', $hooks, $result, $sources);
        }

        if (is_array($payload['theme'] ?? null)) {
            [$settings] = $this->cleaner->split($this->catalog->getThemeFields(), $payload['theme']);
            $result[DbalLayoutProvider::THEME_HOOK] = [[
                'name' => DbalLayoutProvider::THEME_NAME,
                'type' => null,
                'priority' => null,
                'disabled' => false,
                'settings' => $settings,
                'props' => [],
                'blocks' => [],
            ]];
        }

        return $result;
    }

    /**
     * Normalizes a hook and, through its core sections, the hooks below it.
     *
     * @param 'root'|'nested'|null $addable which section types the merchant may add to this hook
     * @param array<mixed> $hooks
     * @param array<string, list<Row>> $result
     * @param list<string> $sources
     */
    private function collect(string $hook, int $depth, ?string $addable, array $hooks, array &$result, array $sources): void
    {
        $names = $this->codeLayout->names($hook);
        if ([] === $names) {
            return;
        }

        if (is_array($hooks[$hook] ?? null)) {
            $result[$hook] = $this->normalizeHook($hook, $hooks[$hook], $addable, $sources);
        }

        if ($depth >= SectionCatalog::MAX_DEPTH) {
            return;
        }

        foreach ($names as $name) {
            $this->collect($hook . '.' . $name, $depth + 1, $this->catalog->acceptsSections($hook, $name) ? 'nested' : null, $hooks, $result, $sources);
        }
    }

    /**
     * @param 'root'|'nested'|null $addable
     * @param array<mixed> $sections
     * @param list<string> $sources
     *
     * @return list<Row>
     */
    private function normalizeHook(string $hook, array $sections, ?string $addable, array $sources): array
    {
        $sections = array_slice(array_values($sections), 0, self::MAX_ITEMS);
        $coreNames = $this->codeLayout->names($hook);

        $rows = [];
        $seen = [];
        foreach ($sections as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $id = is_string($item['id'] ?? null) ? $item['id'] : '';
            $type = is_string($item['type'] ?? null) ? $item['type'] : null;
            if (1 !== preg_match(self::ID_PATTERN, $id) || isset($seen[$id]) || !$this->isKnown($id, $type, $coreNames, $addable)) {
                continue;
            }
            $seen[$id] = true;

            [$settings, $props] = $this->cleaner->split(
                $this->catalog->getFields($hook, $id, $type),
                is_array($item['values'] ?? null) ? $item['values'] : [],
            );

            $label = $this->label($item['label'] ?? null);
            if (null !== $label) {
                $settings[SectionOverride::LABEL_KEY] = $label;
            }
            $blockIds = [];

            $rows[] = [
                'name' => $id,
                'type' => $type,
                'priority' => (count($sections) - $index) * 10,
                'disabled' => false === ($item['visible'] ?? true),
                'settings' => $settings,
                'props' => $props,
                'blocks' => null === $type ? [] : $this->normalizeBlocks($this->catalog->getSectionBlocks($type), $item['blocks'] ?? null, $blockIds, 1, $sources),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string> $coreNames
     * @param 'root'|'nested'|null $addable
     */
    private function isKnown(string $id, ?string $type, array $coreNames, ?string $addable): bool
    {
        if (null === $type) {
            return in_array($id, $coreNames, true);
        }

        $definition = null === $addable ? null : $this->catalog->getSectionType($type);

        return null !== $definition && $definition[$addable] && !in_array($id, $coreNames, true);
    }

    /**
     * @param list<string> $allowed block types the parent accepts
     * @param array<string, true> $seen ids already used in the section
     * @param list<string> $sources
     *
     * @return list<Block>
     */
    private function normalizeBlocks(array $allowed, mixed $blocks, array &$seen, int $depth, array $sources): array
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
            $definition = in_array($type, $allowed, true) ? $this->catalog->getBlockType($type) : null;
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
                $this->bindings($definition['fields'], $block['bindings'] ?? null, $sources),
                $this->normalizeBlocks($this->catalog->getBlockChildren($type), $block['blocks'] ?? null, $seen, $depth + 1, $sources),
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
    private function bindings(array $fields, mixed $bindings, array $sources): array
    {
        $result = [];
        foreach (is_array($bindings) ? $bindings : [] as $name => $binding) {
            if (!is_string($name) || !is_string($binding) || !isset($fields[$name]) || !in_array($fields[$name]['type'], self::BINDABLE_TYPES, true)) {
                continue;
            }
            if (in_array(explode('.', $binding)[0], $sources, true) && null !== $this->catalog->getSourceField($binding)) {
                $result[$name] = $binding;
            }
        }

        return $result;
    }
}
