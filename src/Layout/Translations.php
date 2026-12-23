<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** What a section or a block says in each language, as stored: by locale code and field name. */
final class Translations
{
    /** @return array<string, array<string, mixed>> only the languages that say something */
    public static function fromArray(mixed $data): array
    {
        $translations = [];
        foreach (is_array($data) ? $data : [] as $locale => $values) {
            $texts = is_array($values) ? array_filter($values, 'is_string', \ARRAY_FILTER_USE_KEY) : [];
            if (is_string($locale) && [] !== $texts) {
                $translations[$locale] = $texts;
            }
        }

        return $translations;
    }
}
