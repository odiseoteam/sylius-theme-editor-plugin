<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

final class JsonColumn
{
    /** @return array<mixed> */
    public static function decode(?string $json): array
    {
        if (null === $json || '' === $json) {
            return [];
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    /** @param array<mixed> $values */
    public static function encode(array $values): ?string
    {
        return [] === $values ? null : json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /** @param list<Block> $blocks */
    public static function encodeBlocks(array $blocks): ?string
    {
        return self::encode(array_map(static fn (Block $block): array => $block->toArray(), $blocks));
    }
}
