<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The values a new section or block starts with. Text defaults are translation keys, so a new
 * section gets its sample copy in the language of whoever adds it.
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class Presets
{
    private const TEXT_TYPES = ['text', 'textarea'];

    public function __construct(
        private readonly SectionCatalog $catalog,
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

    /** @return list<array{type: string, values: array<string, mixed>}> the blocks a new section of this type comes with */
    public function blocks(string $sectionType): array
    {
        $blocks = [];
        foreach ($this->catalog->getSectionType($sectionType)['preset_blocks'] ?? [] as $block) {
            $fields = $this->catalog->getBlockType($block['type'])['fields'] ?? null;
            if (null === $fields) {
                continue;
            }

            $values = [];
            foreach ($block['values'] ?? [] as $name => $value) {
                if (isset($fields[$name])) {
                    $values[$name] = $this->localize($fields[$name], $value);
                }
            }
            $blocks[] = ['type' => $block['type'], 'values' => $values];
        }

        return $blocks;
    }

    /** @param Field $field */
    private function localize(array $field, mixed $value): mixed
    {
        return is_string($value) && in_array($field['type'], self::TEXT_TYPES, true) ? $this->translator->trans($value) : $value;
    }
}
