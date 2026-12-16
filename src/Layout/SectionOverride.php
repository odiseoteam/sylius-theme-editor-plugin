<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** One stored change to a hook: tweaks an existing hookable, or adds a section when it has a type. */
final class SectionOverride
{
    /** Settings key that holds the name the merchant gave the section. */
    public const LABEL_KEY = '_label';

    /**
     * @param array<string, mixed> $settings merged into the hookable configuration
     * @param array<string, mixed> $props merged into the component props
     * @param list<Block> $blocks
     */
    public function __construct(
        public readonly string $hookName,
        public readonly string $name,
        public readonly ?string $type = null,
        public readonly ?int $priority = null,
        public readonly bool $disabled = false,
        public readonly array $settings = [],
        public readonly array $props = [],
        public readonly array $blocks = [],
    ) {
    }
}
