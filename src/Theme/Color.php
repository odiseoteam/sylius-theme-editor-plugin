<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

/** Arithmetic over colors written as #rrggbb, already validated. */
final class Color
{
    private const WHITE = '#ffffff';

    private const BLACK = '#000000';

    /** What WCAG asks of normal text. */
    private const READABLE = 4.5;

    private const HOVER_DARKEN = 0.85;

    private const HOVER_LIGHTEN = 0.2;

    /** Under this contrast nobody would tell the hover from the color. */
    private const HOVER_CONTRAST = 1.2;

    /** "15,118,110": what the -rgb variables of Bootstrap hold. */
    public static function rgb(string $hex): string
    {
        return implode(',', self::channels($hex));
    }

    public static function darken(string $hex, float $factor): string
    {
        return self::hex(array_map(static fn (int $channel): float => $channel * $factor, self::channels($hex)));
    }

    /** $weight of $with into $hex: 0 keeps $hex, 1 gives $with. */
    public static function mix(string $hex, string $with, float $weight): string
    {
        $other = self::channels($with);

        return self::hex(array_map(
            static fn (int $channel, int $target): float => $channel + ($target - $channel) * $weight,
            self::channels($hex),
            $other,
        ));
    }

    /** Darker, or lighter when the color is so dark that darker would look the same. */
    public static function hover(string $hex): string
    {
        $darker = self::darken($hex, self::HOVER_DARKEN);

        return self::contrast($hex, $darker) < self::HOVER_CONTRAST ? self::mix($hex, self::WHITE, self::HOVER_LIGHTEN) : $darker;
    }

    public static function contrast(string $a, string $b): float
    {
        $lighter = max(self::luminance($a), self::luminance($b));
        $darker = min(self::luminance($a), self::luminance($b));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /** White while it reads on that background, otherwise the one of the two that reads better. */
    public static function readableOn(string $background): string
    {
        if (self::contrast($background, self::WHITE) >= self::READABLE) {
            return self::WHITE;
        }

        return self::contrast($background, self::BLACK) > self::contrast($background, self::WHITE) ? self::BLACK : self::WHITE;
    }

    /** @return list<int> */
    private static function channels(string $hex): array
    {
        return array_map(static fn (string $pair): int => (int) hexdec($pair), str_split(substr($hex, 1), 2));
    }

    /** @param array<float> $channels */
    private static function hex(array $channels): string
    {
        return '#' . implode('', array_map(
            static fn (float $channel): string => str_pad(dechex((int) round(max(0, min(255, $channel)))), 2, '0', \STR_PAD_LEFT),
            $channels,
        ));
    }

    private static function luminance(string $hex): float
    {
        $linear = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
