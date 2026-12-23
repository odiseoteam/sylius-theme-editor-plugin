<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Theme;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Symfony\Component\Asset\Packages;

/**
 * The @font-face rules of the fonts in use. Each subset is a file of its own: the browser downloads
 * only the ones the page has characters for.
 *
 * @phpstan-import-type Font from SectionCatalog
 */
final class FontFaceCss
{
    private const UNICODE_RANGES = [
        'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
        'latin-ext' => 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF',
    ];

    public function __construct(private readonly Packages $packages)
    {
    }

    /** @param list<Font> $fonts */
    public function build(array $fonts): string
    {
        $css = '';
        foreach ($fonts as $font) {
            $name = self::name($font['family']);
            if (null === $name) {
                continue;
            }

            foreach ($font['files'] as $subset => $file) {
                $range = self::UNICODE_RANGES[$subset] ?? null;
                $css .= sprintf(
                    "@font-face{font-family:'%s';font-style:normal;font-weight:%s;font-display:swap;src:url('%s') format('woff2')%s}",
                    $name,
                    $font['weights'] ?? '400',
                    $this->packages->getUrl($file),
                    null === $range ? '' : ';unicode-range:' . $range,
                );
            }
        }

        return $css;
    }

    /** The family a face declares: the first, quoted, in the stack. */
    public static function name(?string $family): ?string
    {
        return null !== $family && 1 === preg_match('/^([\'"])([^\'"]+)\1/', $family, $match) ? $match[2] : null;
    }
}
