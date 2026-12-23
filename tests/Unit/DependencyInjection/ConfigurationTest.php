<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\DependencyInjection;

use Odiseo\SyliusThemeEditorPlugin\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    private const NIGHT = ['label' => 'Night', 'colors' => ['background' => '#000000', 'text' => '#ffffff', 'primary' => '#fbbf24']];

    /** @param array<string, mixed> $font */
    #[DataProvider('validFonts')]
    public function testAFontIsAccepted(array $font): void
    {
        $config = $this->process(['fonts' => ['x' => $font]]);

        self::assertArrayHasKey('fonts', $config);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function validFonts(): iterable
    {
        yield 'double quotes' => [['label' => 'X', 'family' => '"Lora", serif', 'files' => ['latin' => 'lora.woff2']]];
        yield 'single quotes' => [['label' => 'X', 'family' => "'Lora', serif", 'files' => ['latin' => 'lora.woff2']]];
        yield 'no files' => [['label' => 'X', 'family' => 'Georgia, serif']];
        yield 'the one of the shop' => [['label' => 'X']];
    }

    /** @param array<string, mixed> $font */
    #[DataProvider('fontsThatWouldNeverLoad')]
    public function testAFontWithFilesNeedsAQuotedFamily(array $font): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('A font with files starts its family with the quoted name of the font.');

        $this->process(['fonts' => ['x' => $font]]);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function fontsThatWouldNeverLoad(): iterable
    {
        yield 'not quoted' => [['label' => 'X', 'family' => 'Lora, serif', 'files' => ['latin' => 'lora.woff2']]];
        yield 'mixed quotes' => [['label' => 'X', 'family' => '"Lora\', serif', 'files' => ['latin' => 'lora.woff2']]];
        yield 'no family' => [['label' => 'X', 'files' => ['latin' => 'lora.woff2']]];
    }

    public function testTheColorsOfAStyleAreChecked(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Scheme colors are written as #rrggbb.');

        $this->process(['color_schemes' => ['night' => self::NIGHT], 'theme_presets' => ['x' => ['label' => 'X', 'schemes' => ['night' => ['primary' => 'red']]]]]);
    }

    public function testAStyleOnlyNamesSchemesThatExist(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The style "x" uses the color scheme "nope", which does not exist.');

        $this->process(['color_schemes' => ['night' => self::NIGHT], 'theme_presets' => ['x' => ['label' => 'X', 'schemes' => ['nope' => ['primary' => '#111111']]]]]);
    }

    public function testTheSchemeOfAStyleCanComeFromALaterFile(): void
    {
        $config = $this->process(
            ['theme_presets' => ['x' => ['label' => 'X', 'schemes' => ['night' => ['primary' => '#111111']]]]],
            ['color_schemes' => ['night' => self::NIGHT]],
        );

        self::assertArrayHasKey('theme_presets', $config);
    }

    public function testAnAppCanDropAColorOfAShippedStyle(): void
    {
        $config = $this->process(
            ['color_schemes' => ['night' => self::NIGHT], 'theme_presets' => ['x' => ['label' => 'X', 'schemes' => ['night' => ['primary' => '#111111', 'text' => '#222222']]]]],
            ['theme_presets' => ['x' => ['label' => 'X', 'schemes' => ['night' => ['primary' => null]]]]],
        );

        self::assertSame(['x' => ['label' => 'X', 'schemes' => ['night' => ['primary' => null, 'text' => '#222222']], 'settings' => []]], $config['theme_presets']);
    }

    public function testASchemeNeedsItsThreeColors(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['color_schemes' => ['night' => self::NIGHT]], ['color_schemes' => ['night' => ['label' => 'Night', 'colors' => ['background' => '#000000', 'text' => '#ffffff', 'primary' => null]]]]);
    }

    /** @param string|null $family what the app wants instead of the shipped files */
    #[DataProvider('familiesWithoutFiles')]
    public function testAnAppCanTakeTheFilesOutOfAShippedFont(?string $family): void
    {
        $config = $this->process(
            ['fonts' => ['lora' => ['label' => 'Lora', 'family' => "'Lora', serif", 'files' => ['latin' => 'lora.woff2']]]],
            ['fonts' => ['lora' => ['label' => 'Lora', 'family' => $family, 'files' => []]]],
        );

        self::assertSame(['lora' => ['label' => 'Lora', 'family' => $family, 'files' => [], 'weights' => null]], $config['fonts']);
    }

    /** @return iterable<string, array{string|null}> */
    public static function familiesWithoutFiles(): iterable
    {
        yield 'a system one' => ['Georgia, serif'];
        yield 'the one of the shop' => [null];
    }

    /**
     * @param array<string, mixed> ...$configs
     *
     * @return array<mixed>
     */
    private function process(array ...$configs): array
    {
        return (new Processor())->processConfiguration(new Configuration(), $configs);
    }
}
