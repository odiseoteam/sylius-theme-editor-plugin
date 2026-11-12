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

    /**
     * @param array<mixed> $blocks
     *
     * @return list<array{id: string, type: string, disabled: bool, settings: array<string, mixed>}>
     */
    public static function blocks(array $blocks): array
    {
        $result = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || !is_string($block['id'] ?? null) || !is_string($block['type'] ?? null)) {
                continue;
            }

            /** @var array<string, mixed> $settings */
            $settings = is_array($block['settings'] ?? null) ? $block['settings'] : [];
            $result[] = ['id' => $block['id'], 'type' => $block['type'], 'disabled' => true === ($block['disabled'] ?? false), 'settings' => $settings];
        }

        return $result;
    }
}
