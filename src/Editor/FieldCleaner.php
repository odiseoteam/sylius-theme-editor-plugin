<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;

/**
 * Validates a value the editor sent against its field definition. Null means "not set".
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class FieldCleaner
{
    private const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    private const URL_PATTERN = '~^(https?://|/|#)~i';

    private const MAX_LENGTH = ['text' => 255, 'textarea' => 2000, 'url' => 2000];

    /** @param Field $field */
    public function clean(array $field, mixed $value): string|int|bool|null
    {
        switch ($field['type']) {
            case 'header':
                return null;
            case 'number':
            case 'range':
                if (!is_numeric($value)) {
                    return null;
                }

                return max($field['min'] ?? \PHP_INT_MIN, min($field['max'] ?? \PHP_INT_MAX, (int) $value));
            case 'toggle':
                return is_bool($value) ? $value : null;
            case 'select':
            case 'segmented':
                return is_string($value) && isset($field['options'][$value]) ? $value : null;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ('color' === $field['type']) {
            return 1 === preg_match(self::COLOR_PATTERN, $value) ? strtolower($value) : null;
        }

        $value = mb_substr($value, 0, self::MAX_LENGTH[$field['type']] ?? 255);
        if ('url' === $field['type'] && 1 !== preg_match(self::URL_PATTERN, $value)) {
            return null;
        }

        return '' === $value ? null : $value;
    }

    /**
     * Cleans a map of values and splits it by where each field goes.
     *
     * @param array<string, Field> $fields
     * @param array<mixed> $values
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} settings, then props
     */
    public function split(array $fields, array $values): array
    {
        $settings = $props = [];
        foreach ($fields as $name => $field) {
            $value = $this->clean($field, $values[$name] ?? null);
            if (null === $value) {
                continue;
            }

            if (SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS)) {
                $props[$name] = $value;
            } else {
                $settings[$name] = $value;
            }
        }

        return [$settings, $props];
    }
}
