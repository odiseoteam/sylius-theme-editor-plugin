<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Preview\Marker;

/**
 * Applies a list of changes to a copy of a page. Every change is tried, so all the errors are told
 * at once; with one of them, the copy is of no use.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type Problem from InvalidChangesException
 */
final class ChangeSet
{
    public const LIMIT = 50;

    private const PLACES = ['after', 'before', 'parent'];

    private const TAKES = [
        'add' => ['action', 'type', ...self::PLACES, 'values', 'blocks', 'name'],
        'update' => ['action', 'key', 'values', 'visible', 'name'],
        'move' => ['action', 'key', ...self::PLACES],
        'remove' => ['action', 'key'],
    ];

    public readonly ThemeTree $tree;

    /** @var list<string> the keys of what was added, in the order of the changes */
    public array $added = [];

    /** @var list<array{key: string, field: string, stored: mixed}> the rich text something was taken out of */
    public array $sanitized = [];

    /** @var list<array{ThemeNode, string, mixed}> the same, while the keys can still change */
    private array $altered = [];

    /** @var list<Problem> */
    private array $errors = [];

    private int $change = 0;

    /**
     * @param string $root the hook of the template of the page: where a section goes when nobody says
     * @param list<string> $held the keys of what holds content nothing defines now, see UnavailableContent
     */
    public function __construct(
        private readonly SectionCatalog $catalog,
        private readonly ValueChecker $checker,
        private readonly Presets $presets,
        ThemeTree $tree,
        private readonly string $root,
        private readonly ?string $locale,
        private readonly ?string $defaultLocale,
        private readonly array $held = [],
    ) {
        $this->tree = clone $tree;
    }

    /**
     * @param array<mixed> $changes
     *
     * @throws InvalidChangesException
     */
    public function apply(array $changes): void
    {
        if ([] === $changes || count($changes) > self::LIMIT) {
            throw new InvalidChangesException([['message' => sprintf('It takes from one to %1$d changes. Send %1$d changes at most each time.', self::LIMIT)]]);
        }

        foreach (array_values($changes) as $index => $change) {
            $this->change = $index;
            $action = is_array($change) ? ($change['action'] ?? null) : null;
            if (!is_array($change) || !is_string($action) || !isset(self::TAKES[$action])) {
                $this->fail(sprintf('It needs an action: %s.', implode(', ', array_keys(self::TAKES))));

                continue;
            }

            try {
                $this->takesOnly($change, self::TAKES[$action]);
                if ('update' !== $action && !$this->isDefaultLocale()) {
                    throw new RequestException(sprintf('Everything is in the same place in every language. Do this in the default one, %s.', $this->defaultLocale));
                }
                match ($action) {
                    'add' => $this->add($change),
                    'update' => $this->update($change),
                    'move' => $this->move($change),
                    'remove' => $this->remove($change),
                };
            } catch (RequestException $exception) {
                $this->fail($exception->getMessage());
            }
        }

        if ([] !== $this->errors) {
            throw new InvalidChangesException($this->errors);
        }
        foreach ($this->altered as [$node, $field, $stored]) {
            $this->sanitized[] = ['key' => $node->key, 'field' => $field, 'stored' => $stored];
        }
    }

    /** @param array<mixed> $change */
    private function add(array $change): void
    {
        [$parent, $index] = $this->place($change) ?? [$this->root, count($this->tree->childrenOf($this->root))];
        $type = $this->accepted($parent, $change['type'] ?? null);

        $isBlock = $parent instanceof ThemeNode && null !== $parent->type;
        $node = $this->create($type, $isBlock, $change, '');
        $this->insert($node, $parent, $index);
        $this->added[] = $node->key;
    }

    /** @param array<mixed> $change */
    private function update(array $change): void
    {
        $node = $this->node($change['key'] ?? null);
        if ([] === array_intersect_key($change, ['values' => true, 'visible' => true, 'name' => true])) {
            throw new RequestException('It needs something to change: values, visible, name.');
        }

        $isDefault = $this->isDefaultLocale();
        $sameInAll = sprintf('It is the same in every language. Change it in the default one, %s.', $this->defaultLocale);
        foreach ($isDefault ? [] : ['visible', 'name'] as $property) {
            if (array_key_exists($property, $change)) {
                $this->fail($sameInAll, $property);
            }
        }
        if ($isDefault && array_key_exists('visible', $change)) {
            is_bool($change['visible']) ? $node->visible = $change['visible'] : $this->fail('It has to be true or false.', 'visible');
        }
        if ($isDefault && array_key_exists('name', $change)) {
            $this->name($node, $change['name'], 'name');
        }

        foreach ($this->values($change) as $name => $value) {
            $field = $node->fields[$name] ?? null;
            if (null !== $field && isset($node->bindings[$name])) {
                $this->fail(sprintf('It shows "%s", from the page. Someone has to disconnect it in the editor first.', $node->bindings[$name]), $name);
            } elseif (null !== $field && !$isDefault && !SectionCatalog::isTranslatable($field)) {
                $this->fail($sameInAll, $name);
            } elseif ($this->check($node->fields, $name, $value, $name, $clean)) {
                // The default language has a text of its own only when it was not the default one before.
                $isCommon = $isDefault && !isset($node->translations[(string) $this->locale][$name]);
                $this->write($node, $name, $clean, $isCommon);
                $this->noteAltered($node, $name, $value, $clean);
            }
        }
    }

    /** @param array<mixed> $change */
    private function move(array $change): void
    {
        $node = $this->node($change['key'] ?? null);
        [$parent, $index] = $this->place($change) ?? throw new RequestException('It needs a place: "after", "before" or "parent".');
        foreach (self::PLACES as $place) {
            foreach ($node->all() as $inside) {
                if ($inside->key === ($change[$place] ?? null)) {
                    throw new RequestException('It cannot go inside itself.');
                }
            }
        }

        $from = $this->tree->parentOf($node);
        if ($from === $parent) {
            $siblings = $this->tree->childrenOf($parent);
            $index -= array_search($node, $siblings, true) < $index ? 1 : 0;
        } elseif (null === $node->type) {
            throw new RequestException('It is part of the shop: it only moves among the sections next to it.');
        } else {
            $this->accepted($parent, $node->type);
            // Something can be both, with fields of its own in each.
            $isForBlocks = $parent instanceof ThemeNode && null !== $parent->type;
            if ($node->isBlock !== $isForBlocks) {
                throw new RequestException($node->isBlock ? 'It is a block, and only sections go there.' : 'It is a section, and only blocks go there.');
            }
            $leaves = !$isForBlocks || $this->sectionOf($node) !== $this->sectionOf($parent);
            foreach ($node->all() as $inside) {
                if ($leaves && in_array($inside->key, $this->held, true)) {
                    throw new RequestException('It holds content of a plugin that is not installed now, which would be lost. It can only move inside where it is.');
                }
                if ([] !== $inside->bindings && $this->hookOf($parent) !== $this->root && !str_starts_with($this->hookOf($parent), $this->root . '.')) {
                    throw new RequestException('It shows data of this page, which the header and the footer do not have.');
                }
            }
        }

        $this->take($node);
        $this->insert($node, $parent, $index);
    }

    /** @param array<mixed> $change */
    private function remove(array $change): void
    {
        $node = $this->node($change['key'] ?? null);
        if (null === $node->type) {
            throw new RequestException('It is part of the shop and cannot be removed. Hide it with "update" and "visible": false.');
        }

        $this->take($node);
    }

    // --- places ----------------------------------------------------------------------------------

    /**
     * @param array<mixed> $change
     *
     * @return array{ThemeNode|string, int}|null what to put it in, and before which of its children; null when it does not say
     */
    private function place(array $change): ?array
    {
        $places = array_values(array_filter(self::PLACES, static fn (string $place): bool => isset($change[$place])));
        if ([] === $places) {
            return null;
        }
        if (count($places) > 1) {
            throw new RequestException('Say one place only: "after", "before" or "parent".');
        }

        $key = $change[$places[0]];
        if ('parent' === $places[0]) {
            $parent = is_string($key) && isset($this->tree->groups[$key]) ? $key : $this->node($key);

            return [$parent, count($this->tree->childrenOf($parent))];
        }

        $sibling = $this->node($key);
        $parent = $this->tree->parentOf($sibling) ?? $this->root;

        return [$parent, (int) array_search($sibling, $this->tree->childrenOf($parent), true) + ('after' === $places[0] ? 1 : 0)];
    }

    private function node(mixed $key): ThemeNode
    {
        if (!is_string($key)) {
            throw new RequestException('It needs the key of a section or a block.');
        }

        return $this->tree->find($key) ?? throw new RequestException(sprintf('There is nothing with the key "%s" in this page.', $key));
    }

    /** Only the texts change from one language to another. */
    private function isDefaultLocale(): bool
    {
        return $this->locale === $this->defaultLocale;
    }

    /** The type, when it can go there. */
    private function accepted(ThemeNode|string $parent, mixed $type): string
    {
        $accepts = match (true) {
            is_string($parent) => array_keys(array_filter($this->catalog->getSectionTypes(), static fn (array $definition): bool => $definition['root'])),
            $parent->isBlock => $this->catalog->getBlockChildren((string) $parent->type),
            null !== $parent->type => $this->catalog->getSectionBlocks($parent->type),
            $parent->acceptsSections => array_keys(array_filter($this->catalog->getSectionTypes(), static fn (array $definition): bool => $definition['nested'])),
            default => [],
        };

        return $this->oneOf($accepts, $type);
    }

    /** @param list<string> $accepts */
    private function oneOf(array $accepts, mixed $type): string
    {
        if ([] === $accepts) {
            throw new RequestException('Nothing can be added there.');
        }
        if (!is_string($type) || !in_array($type, $accepts, true)) {
            throw new RequestException(sprintf('%s cannot go there. It accepts: %s.', is_string($type) ? '"' . $type . '"' : 'Something without a type', implode(', ', $accepts)));
        }

        return $type;
    }

    private function hookOf(ThemeNode|string $parent): string
    {
        return is_string($parent) ? $parent : ($parent->childHook ?? explode('|', $parent->key)[0]);
    }

    private function take(ThemeNode $node): void
    {
        $parent = $this->tree->parentOf($node) ?? $this->root;
        $this->tree->setChildrenOf($parent, array_values(array_filter($this->tree->childrenOf($parent), static fn (ThemeNode $child): bool => $child !== $node)));
    }

    private function insert(ThemeNode $node, ThemeNode|string $parent, int $index): void
    {
        $siblings = $this->tree->childrenOf($parent);
        if (count($siblings) >= DraftNormalizer::MAX_ITEMS) {
            throw new RequestException(sprintf('There is no room there: %d at most.', DraftNormalizer::MAX_ITEMS));
        }

        $ids = array_map(static fn (ThemeNode $sibling): string => $sibling->id, $siblings);
        array_splice($siblings, $index, 0, [$node]);

        if (is_string($parent) || null === $parent->type) {
            $this->rename($node, $ids);
            $section = $node;
            $taken = [];
            $new = $node->children;
            $node->key = Marker::nodeKey($this->hookOf($parent), $node->id);
        } else {
            $section = $this->sectionOf($parent);
            $taken = $this->blockIds($section->children);
            $new = [$node];
        }
        $this->tree->setChildrenOf($parent, $siblings);

        foreach ($new as $added) {
            foreach ($added->all() as $block) {
                $this->rename($block, $taken);
                $taken[] = $block->id;
                $block->key = $section->key . '|' . $block->id;
            }
        }
        if (count($taken) > DraftNormalizer::MAX_BLOCKS) {
            throw new RequestException(sprintf('There is no room there: %d blocks at most in a section.', DraftNormalizer::MAX_BLOCKS));
        }
        if (null !== $section->type && $this->height($section) - 1 > SectionCatalog::MAX_BLOCK_DEPTH) {
            throw new RequestException(sprintf('Blocks nest %d levels at most.', SectionCatalog::MAX_BLOCK_DEPTH));
        }
    }

    /**
     * @param list<ThemeNode> $blocks
     *
     * @return list<string>
     */
    private function blockIds(array $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            foreach ($block->all() as $inside) {
                $ids[] = $inside->id;
            }
        }

        return $ids;
    }

    /** @param list<string> $taken */
    private function rename(ThemeNode $node, array $taken): void
    {
        while ('' === $node->id || in_array($node->id, $taken, true)) {
            $type = (string) preg_replace('/[^a-z0-9_]+/', '_', strtolower((string) $node->type));
            $node->id = substr($type, 0, 50) . '_' . bin2hex(random_bytes(4));
        }
    }

    private function sectionOf(ThemeNode $node): ThemeNode
    {
        while ($node->isBlock) {
            $parent = $this->tree->parentOf($node);
            if (!$parent instanceof ThemeNode) {
                throw new \LogicException(sprintf('The block "%s" is in no section.', $node->key));
            }
            $node = $parent;
        }

        return $node;
    }

    private function height(ThemeNode $node): int
    {
        return 1 + max([0, ...array_map($this->height(...), $node->children)]);
    }

    // --- what is new -----------------------------------------------------------------------------

    /**
     * A section or a block with what it starts with in the editor, and what the change says over it.
     *
     * @param array<mixed> $change
     * @param string $path where it is in the change, to say where an error is
     */
    private function create(string $type, bool $isBlock, array $change, string $path): ThemeNode
    {
        $definition = $isBlock ? $this->catalog->getBlockType($type) : $this->catalog->getSectionType($type);
        $fields = $definition['fields'] ?? [];
        $node = new ThemeNode('', '', $type, $isBlock, $type, null, true, $fields, $this->presets->defaults($fields));
        foreach ($this->values($change) as $name => $value) {
            if ($this->check($fields, $name, $value, $path . $name, $clean)) {
                $this->write($node, $name, $clean, true);
                $this->noteAltered($node, $name, $value, $clean);
            }
        }
        $this->name($node, $change['name'] ?? null, $path . 'name');
        $node->children = $isBlock
            ? $this->newBlocks($change, $this->catalog->getBlockChildren($type), $this->presets->blockChildren($this->catalog, $type), $path)
            : $this->newBlocks($change, $this->catalog->getSectionBlocks($type), $this->presets->sectionBlocks($this->catalog, $type), $path);

        return $node;
    }

    /**
     * @param array<mixed> $change
     * @param list<string> $accepts
     * @param list<Block> $presets
     *
     * @return list<ThemeNode>
     */
    private function newBlocks(array $change, array $accepts, array $presets, string $path): array
    {
        $blocks = $change['blocks'] ?? null;
        if (null === $blocks) {
            return array_map($this->preset(...), $presets);
        }
        if (!is_array($blocks) || !array_is_list($blocks)) {
            throw new RequestException('The blocks have to be a list.');
        }
        if (count($blocks) > DraftNormalizer::MAX_ITEMS) {
            throw new RequestException(sprintf('There is no room there: %d at most.', DraftNormalizer::MAX_ITEMS));
        }

        $nodes = [];
        foreach ($blocks as $index => $block) {
            $at = sprintf('%sblocks.%d', $path, $index);

            try {
                if (!is_array($block)) {
                    throw new RequestException('It has to be an object with a type.');
                }
                $this->takesOnly($block, ['type', 'values', 'blocks', 'name']);
                $nodes[] = $this->create($this->oneOf($accepts, $block['type'] ?? null), true, $block, $at . '.');
            } catch (RequestException $exception) {
                $this->fail($exception->getMessage(), $at);
            }
        }

        return $nodes;
    }

    private function preset(Block $block): ThemeNode
    {
        $node = new ThemeNode('', '', $block->type, true, $block->type, null, true, $this->catalog->getBlockType($block->type)['fields'] ?? [], $block->settings);
        $node->children = array_map($this->preset(...), $block->children);

        return $node;
    }

    // --- values ----------------------------------------------------------------------------------

    /**
     * @param array<mixed> $change
     *
     * @return array<string, mixed>
     */
    private function values(array $change): array
    {
        $given = $change['values'] ?? [];
        if (!is_array($given) || ([] !== $given && array_is_list($given))) {
            throw new RequestException('The values have to be an object, by field.');
        }
        $values = [];
        foreach ($given as $name => $value) {
            $values[(string) $name] = $value;
        }

        return $values;
    }

    /**
     * @param array<string, Field> $fields
     * @param string $path where to say the error is
     *
     * @param-out string|int|bool|null $clean
     */
    private function check(array $fields, string $name, mixed $value, string $path, mixed &$clean): bool
    {
        $clean = null;

        try {
            if (!isset($fields[$name]) || 'header' === $fields[$name]['type']) {
                $names = array_keys(array_filter($fields, static fn (array $field): bool => 'header' !== $field['type']));

                throw new RequestException([] === $names ? 'There is no such field. It has none.' : sprintf('There is no such field. It has: %s.', implode(', ', $names)));
            }
            $clean = $this->checker->check($fields[$name], $value);
        } catch (RequestException $exception) {
            $this->fail($exception->getMessage(), $path);

            return false;
        }

        return true;
    }

    /** How the editor lists it; null for the one of its type. */
    private function name(ThemeNode $node, mixed $name, string $path): void
    {
        $name = is_string($name) ? trim(strip_tags($name)) : $name;
        if (null === $name || (is_string($name) && mb_strlen($name) <= DraftNormalizer::LABEL_LENGTH)) {
            $node->name = '' === $name ? null : $name;
        } else {
            $this->fail(sprintf('It has to be a text of %d characters at most, or null.', DraftNormalizer::LABEL_LENGTH), $path);
        }
    }

    private function write(ThemeNode $node, string $name, string|int|bool|null $value, bool $isCommon): void
    {
        $locale = (string) $this->locale;
        if ($isCommon) {
            unset($node->values[$name]);
            if (null !== $value) {
                $node->values[$name] = $value;
            }

            return;
        }

        unset($node->translations[$locale][$name]);
        if (null !== $value) {
            $node->translations[$locale][$name] = $value;
        }
        $node->translations = array_filter($node->translations);
    }

    /** Plain text always becomes paragraphs: that is nothing to tell. */
    private function noteAltered(ThemeNode $node, string $name, mixed $given, mixed $stored): void
    {
        if ('richtext' === $node->fields[$name]['type'] && is_string($given) && trim($given) !== $stored && 1 === preg_match('~<[a-z/!]~i', $given)) {
            $this->altered[] = [$node, $name, $stored];
        }
    }

    /**
     * @param array<mixed> $given
     * @param list<string> $takes
     */
    private function takesOnly(array $given, array $takes): void
    {
        $unknown = array_diff(array_map('strval', array_keys($given)), $takes);
        if ([] !== $unknown) {
            throw new RequestException(sprintf('It does not take "%s". It takes: %s.', implode('", "', $unknown), implode(', ', $takes)));
        }
    }

    private function fail(string $message, ?string $field = null): void
    {
        $this->errors[] = ['change' => $this->change] + (null === $field ? [] : ['field' => $field]) + ['message' => $message];
    }
}
