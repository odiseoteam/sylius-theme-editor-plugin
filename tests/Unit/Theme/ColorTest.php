<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Theme;

use Odiseo\SyliusThemeEditorPlugin\Theme\Color;
use PHPUnit\Framework\TestCase;

final class ColorTest extends TestCase
{
    public function testItSplitsAColorIntoChannels(): void
    {
        self::assertSame('15,118,110', Color::rgb('#0f766e'));
    }

    public function testItMixesTwoColors(): void
    {
        self::assertSame('#000000', Color::mix('#000000', '#ffffff', 0.0));
        self::assertSame('#808080', Color::mix('#000000', '#ffffff', 0.5));
        self::assertSame('#ffffff', Color::mix('#000000', '#ffffff', 1.0));
    }

    public function testItDarkens(): void
    {
        self::assertSame('#0d6c5d', Color::darken('#0f7f6d', 0.85));
    }

    public function testItMeasuresContrastAsWcagDoes(): void
    {
        self::assertEqualsWithDelta(21.0, Color::contrast('#000000', '#ffffff'), 0.01);
        self::assertEqualsWithDelta(5.47, Color::contrast('#0f766e', '#ffffff'), 0.01);
        self::assertEqualsWithDelta(5.47, Color::contrast('#ffffff', '#0f766e'), 0.01);
    }

    public function testTextOnAColorIsWhiteWhileItReads(): void
    {
        self::assertSame('#ffffff', Color::readableOn('#0f766e'));
        self::assertSame('#000000', Color::readableOn('#22b99a'));
        self::assertSame('#000000', Color::readableOn('#ffffff'));
    }
}
