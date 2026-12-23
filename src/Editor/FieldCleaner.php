<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;

/**
 * Validates a value the editor sent against its field definition. Null means "not set".
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class FieldCleaner
{
    private const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    private const URL_PATTERN = '~^(https?://|/|#)~i';

    private const IMAGE_PATTERN = '~^(https?://|/)~i';

    private const LINK_PATTERN = '~^(https?://|/|#|mailto:|tel:)~i';

    private const MAX_LENGTH = ['text' => 255, 'textarea' => 2000, 'url' => 2000, 'image' => 2000, 'link' => 2000];

    private const RICH_TEXT_MAX_LENGTH = 20000;

    private const LOCALE_PATTERN = '/^[A-Za-z]{2,4}(_[A-Za-z0-9]{2,8}){0,3}$/';

    private const MAX_LOCALES = 100;

    public function __construct(private readonly RichTextSanitizer $sanitizer)
    {
    }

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
            case 'color_scheme':
            case 'font':
                return is_string($value) && isset($field['options'][$value]) ? $value : null;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ('richtext' === $field['type']) {
            $value = $this->sanitizer->sanitize(mb_substr($value, 0, self::RICH_TEXT_MAX_LENGTH));

            return '' === $value ? null : $value;
        }

        if ('color' === $field['type']) {
            return 1 === preg_match(self::COLOR_PATTERN, $value) ? strtolower($value) : null;
        }

        $value = mb_substr($value, 0, self::MAX_LENGTH[$field['type']] ?? 255);
        $valid = match ($field['type']) {
            'url' => 1 === preg_match(self::URL_PATTERN, $value),
            'image' => 1 === preg_match(self::IMAGE_PATTERN, $value),
            'link' => 1 === preg_match(self::LINK_PATTERN, $value) || 1 === preg_match(LinkCatalog::REFERENCE_PATTERN, $value),
            default => true,
        };
        if (!$valid) {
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

    /**
     * Cleans what a section or a block says in each language, the ones the channel no longer has
     * included: a block that moves takes them along.
     *
     * @param array<string, Field> $fields
     *
     * @return array<string, array<string, mixed>> by locale and field, without the languages that say nothing
     */
    public function translations(array $fields, mixed $translations): array
    {
        $fields = array_filter($fields, SectionCatalog::isTranslatable(...));
        $result = [];
        foreach (array_slice(is_array($translations) ? $translations : [], 0, self::MAX_LOCALES, true) as $locale => $values) {
            if (is_string($locale) && 1 === preg_match(self::LOCALE_PATTERN, $locale) && is_array($values)) {
                [$settings, $props] = $this->split($fields, $values);
                $result[$locale] = $settings + $props;
            }
        }

        return array_filter($result);
    }
}
