<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

final class JsonColumn
{
    /** @return array<string, mixed> */
    public static function decode(?string $json): array
    {
        if (null === $json || '' === $json) {
            return [];
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }

        /** @var array<string, mixed> $values */
        $values = $data;

        return $values;
    }

    /** @param array<string, mixed> $values */
    public static function encode(array $values): ?string
    {
        return [] === $values ? null : json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }
}
