<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

/**
 * HTML comments that delimit hooks, sections and blocks in preview. Comments do not change the DOM
 * structure, so the page lays out exactly as it does live.
 */
final class Marker
{
    public static function nodeKey(string $hook, string $name, ?string $blockId = null): string
    {
        return $hook . '|' . $name . (null === $blockId ? '' : '|' . $blockId);
    }

    public static function wrapHook(string $hook, string $html): string
    {
        return sprintf('<!--te-hook:%1$s-->%2$s<!--/te-hook:%1$s-->', self::safe($hook), $html);
    }

    public static function wrapNode(string $key, string $html): string
    {
        return self::open($key) . $html . self::close($key);
    }

    public static function open(string $key): string
    {
        return sprintf('<!--te-node:%s-->', self::safe($key));
    }

    public static function close(string $key): string
    {
        return sprintf('<!--/te-node:%s-->', self::safe($key));
    }

    private static function safe(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_.|#]/', '', $value);
    }
}
