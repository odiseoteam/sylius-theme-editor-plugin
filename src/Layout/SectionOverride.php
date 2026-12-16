<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** What the merchant changed of a section: tweaks one configured in code, or adds one when it has a type. */
final class SectionOverride
{
    /**
     * @param array<string, mixed> $settings merged into the hookable configuration
     * @param array<string, mixed> $props merged into the component props
     * @param list<Block> $blocks
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $type = null,
        public readonly bool $disabled = false,
        public readonly array $settings = [],
        public readonly array $props = [],
        public readonly ?string $label = null,
        public readonly array $blocks = [],
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(string $name, array $data): self
    {
        /** @var array<string, mixed> $settings */
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        /** @var array<string, mixed> $props */
        $props = is_array($data['props'] ?? null) ? $data['props'] : [];

        return new self(
            $name,
            is_string($data['type'] ?? null) ? $data['type'] : null,
            true === ($data['disabled'] ?? false),
            $settings,
            $props,
            is_string($data['label'] ?? null) ? $data['label'] : null,
            Block::listFromArray($data['blocks'] ?? null),
        );
    }

    /** @return array<string, mixed> empty for a section configured in code that nobody changed */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'disabled' => $this->disabled,
            'settings' => $this->settings,
            'props' => $this->props,
            'label' => $this->label,
            'blocks' => array_map(static fn (Block $block): array => $block->toArray(), $this->blocks),
        ], static fn (mixed $value): bool => null !== $value && [] !== $value && false !== $value);
    }
}
