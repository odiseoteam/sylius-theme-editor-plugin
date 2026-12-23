<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;

/**
 * A section or a block of a page, as EditorStateBuilder describes it.
 *
 * @phpstan-import-type Field from SectionCatalog
 *
 * @phpstan-type State array{key: string, id: string, type: string|null, kind: string, label: string, name: string|null, visible: bool, fields: list<array<string, mixed>>, values: object, translations: object, defaults: object, bindings?: object, childHook?: string|null, accepts?: bool, children: list<array<string, mixed>>}
 */
final class ThemeNode
{
    /** @var list<self> */
    public array $children = [];

    /**
     * @param string|null $type null for a section configured in code
     * @param string|null $name the one the merchant gave it
     * @param array<string, Field> $fields
     * @param array<string, mixed> $values the common ones
     * @param array<string, array<string, mixed>> $translations by language and field
     * @param array<string, mixed> $defaults what it shows when nothing is set
     * @param array<string, string> $bindings the data of the page each field shows
     * @param string|null $childHook the zone its children are in; null when they are blocks, or it has none
     * @param bool $acceptsSections whether sections can be added among its children
     */
    public function __construct(
        public string $key,
        public string $id,
        public readonly ?string $type,
        public readonly bool $isBlock,
        public readonly string $label,
        public ?string $name,
        public bool $visible,
        public readonly array $fields,
        public array $values,
        public array $translations = [],
        public readonly array $defaults = [],
        public readonly array $bindings = [],
        public readonly ?string $childHook = null,
        public readonly bool $acceptsSections = false,
    ) {
    }

    /** @param array<string, mixed> $described */
    public static function fromState(array $described): self
    {
        /** @var State $state */
        $state = $described;
        /** @var array<string, Field> $fields */
        $fields = array_column($state['fields'], null, 'name');
        /** @var array<string, array<string, mixed>> $translations */
        $translations = array_map(static fn (mixed $values): array => (array) $values, (array) $state['translations']);
        /** @var array<string, mixed> $values */
        $values = (array) $state['values'];
        /** @var array<string, mixed> $defaults */
        $defaults = (array) $state['defaults'];
        /** @var array<string, string> $bindings */
        $bindings = (array) ($state['bindings'] ?? []);

        $node = new self(
            $state['key'],
            $state['id'],
            $state['type'],
            'block' === $state['kind'],
            $state['label'],
            $state['name'],
            $state['visible'],
            $fields,
            $values,
            array_filter($translations),
            $defaults,
            $bindings,
            $state['childHook'] ?? null,
            $state['accepts'] ?? false,
        );
        $node->children = array_map(self::fromState(...), $state['children']);

        return $node;
    }

    public function __clone()
    {
        $this->children = array_map(static fn (self $child): self => clone $child, $this->children);
    }

    /** @return array<string, mixed> what the shop shows in a language, without what comes from the code */
    public function shownIn(?string $locale): array
    {
        return array_replace($this->values, $this->translations[(string) $locale] ?? []);
    }

    /** @return array<string, mixed> as DraftNormalizer takes it */
    public function toDraft(): array
    {
        $draft = [
            'id' => $this->id,
            'type' => $this->type,
            'visible' => $this->visible,
            'values' => $this->values,
            'translations' => $this->translations,
            'label' => $this->name,
        ];
        if (null === $this->type) {
            return $draft;
        }

        return $draft + ['bindings' => $this->bindings, 'blocks' => array_map(static fn (self $child): array => $child->toDraft(), $this->children)];
    }

    /** @return iterable<self> itself and everything below it */
    public function all(): iterable
    {
        yield $this;
        foreach ($this->children as $child) {
            yield from $child->all();
        }
    }
}
