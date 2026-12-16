<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The values a new section or block starts with. Text defaults are translation keys, so a new
 * section gets its sample copy in the language of whoever adds it.
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class Presets
{
    private const TEXT_TYPES = ['text', 'textarea', 'richtext'];

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param array<string, Field> $fields
     *
     * @return array<string, mixed>
     */
    public function defaults(array $fields): array
    {
        $defaults = [];
        foreach ($fields as $name => $field) {
            if (isset($field['default'])) {
                $defaults[$name] = $this->localize($field, $field['default']);
            }
        }

        return $defaults;
    }

    /** @return list<Block> the blocks a new section of this type comes with */
    public function sectionBlocks(SectionCatalog $catalog, string $sectionType): array
    {
        return $this->blocks($catalog, $catalog->getSectionType($sectionType)['preset_blocks'] ?? [], $catalog->getSectionBlocks($sectionType), 1);
    }

    /** @return list<Block> the blocks a new container block of this type comes with */
    public function blockChildren(SectionCatalog $catalog, string $blockType): array
    {
        return $this->blocks($catalog, $catalog->getBlockType($blockType)['preset_blocks'] ?? [], $catalog->getBlockChildren($blockType), 1);
    }

    /**
     * @param array<mixed> $presets
     * @param list<string> $allowed
     *
     * @return list<Block>
     */
    private function blocks(SectionCatalog $catalog, array $presets, array $allowed, int $depth): array
    {
        $blocks = [];
        foreach ($depth > SectionCatalog::MAX_BLOCK_DEPTH ? [] : $presets as $index => $preset) {
            $code = is_array($preset) && is_string($preset['type'] ?? null) ? $preset['type'] : '';
            $type = in_array($code, $allowed, true) ? $catalog->getBlockType($code) : null;
            if (null === $type || !is_array($preset)) {
                continue;
            }

            $values = $this->defaults($type['fields']);
            foreach (is_array($preset['values'] ?? null) ? $preset['values'] : [] as $name => $value) {
                if (is_string($name) && isset($type['fields'][$name])) {
                    $values[$name] = $this->localize($type['fields'][$name], $value);
                }
            }

            $blocks[] = new Block(
                sprintf('preset_%d_%d', $depth, $index),
                $code,
                false,
                $values,
                null,
                [],
                $this->blocks($catalog, is_array($preset['blocks'] ?? null) ? $preset['blocks'] : $type['preset_blocks'], $catalog->getBlockChildren($code), $depth + 1),
            );
        }

        return $blocks;
    }

    /** @param Field $field */
    private function localize(array $field, mixed $value): mixed
    {
        return is_string($value) && in_array($field['type'], self::TEXT_TYPES, true) ? $this->translator->trans($value) : $value;
    }
}
