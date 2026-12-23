<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** A block of an added section. Container blocks hold other blocks. */
final class Block
{
    /**
     * @param array<string, mixed> $settings
     * @param array<string, string> $bindings field name => dynamic source, as "source.field"
     * @param list<Block> $children
     * @param array<string, array<string, mixed>> $translations the settings that are other ones in a language
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly bool $disabled = false,
        public readonly array $settings = [],
        public readonly ?string $label = null,
        public readonly array $bindings = [],
        public readonly array $children = [],
        public readonly array $translations = [],
    ) {
    }

    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_string($data['id'] ?? null) || !is_string($data['type'] ?? null)) {
            return null;
        }

        /** @var array<string, mixed> $settings */
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $bindings = [];
        foreach (is_array($data['bindings'] ?? null) ? $data['bindings'] : [] as $field => $source) {
            if (is_string($field) && is_string($source)) {
                $bindings[$field] = $source;
            }
        }

        return new self(
            $data['id'],
            $data['type'],
            true === ($data['disabled'] ?? false),
            $settings,
            is_string($data['label'] ?? null) ? $data['label'] : null,
            $bindings,
            self::listFromArray($data['blocks'] ?? null),
            Translations::fromArray($data['translations'] ?? null),
        );
    }

    /** @return list<Block> */
    public static function listFromArray(mixed $data): array
    {
        $blocks = [];
        foreach (is_array($data) ? $data : [] as $item) {
            $block = self::fromArray($item);
            if (null !== $block) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'type' => $this->type,
            'disabled' => $this->disabled,
            'settings' => $this->settings,
            'translations' => $this->translations,
            'label' => $this->label,
            'bindings' => $this->bindings,
            'blocks' => array_map(static fn (Block $block): array => $block->toArray(), $this->children),
        ], static fn (mixed $value): bool => null !== $value && [] !== $value && false !== $value);
    }
}
