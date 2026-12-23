<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Fixture;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\FileLocatorInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The demo is written by hand: it must hold only what a merchant could have done in the editor.
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class DefaultFixturesTest extends KernelTestCase
{
    private const IMAGE = '/media/demo.webp';

    private SectionCatalog $catalog;

    private FieldCleaner $cleaner;

    protected function setUp(): void
    {
        /** @var SectionCatalog $catalog */
        $catalog = self::getContainer()->get('odiseo_theme_editor.catalog');
        $this->catalog = $catalog;
        $this->cleaner = new FieldCleaner(new RichTextSanitizer());
    }

    public function testEveryTypeUsedByTheDemoIsConfigured(): void
    {
        $options = self::demo();
        self::assertNotSame([], $options['zones']);
        self::assertNotSame([], $options['draft_zones']);

        $this->assertValues($this->catalog->getThemeFields(), $options['theme'], 'theme');
        foreach ([...array_values($options['zones']), ...array_values($options['draft_zones'])] as $index => $document) {
            $hook = [...array_keys($options['zones']), ...array_keys($options['draft_zones'])][$index];
            $zone = ZoneLayout::fromDocument($document);
            self::assertEquals($document, $zone->toDocument(), $hook);

            foreach ($zone->sections as $name => $section) {
                if (null !== $section->type) {
                    self::assertNotNull($this->catalog->getSectionType($section->type), $section->type);
                    self::assertContains($name, $zone->order, 'An added section has a place.');
                }
                $fields = $this->catalog->getFields($hook, $name, $section->type);
                $this->assertValues($fields, $section->settings + $section->props, $hook . '|' . $name);
                $this->assertTranslated($fields, $section->settings + $section->props, $section->translations, $hook . '|' . $name);
                $this->assertBlocks(null === $section->type ? [] : $this->catalog->getSectionBlocks($section->type), $section->blocks);
            }
        }
    }

    public function testEveryImageOfTheDemoExists(): void
    {
        $images = self::demo()['images'];
        self::assertNotSame([], $images);

        /** @var FileLocatorInterface $locator */
        $locator = self::getContainer()->get('file_locator');
        foreach ($images as $path) {
            self::assertFileExists((string) $locator->locate($path));
        }
    }

    /**
     * @param list<string> $allowed
     * @param list<Block> $blocks
     */
    private function assertBlocks(array $allowed, array $blocks): void
    {
        self::assertSame(array_unique(array_column($blocks, 'id')), array_column($blocks, 'id'));
        foreach ($blocks as $block) {
            self::assertContains($block->type, $allowed);
            $fields = $this->catalog->getBlockType($block->type)['fields'] ?? [];
            $this->assertValues($fields, $block->settings, $block->id);
            $this->assertTranslated($fields, $block->settings, $block->translations, $block->id);
            $this->assertBlocks($this->catalog->getBlockChildren($block->type), $block->children);
        }
    }

    /**
     * @param array<string, Field> $fields
     * @param array<string, mixed> $values
     */
    private function assertValues(array $fields, array $values, string $where): void
    {
        foreach ($values as $name => $value) {
            self::assertArrayHasKey($name, $fields, $where);
            $value = is_string($value) && str_starts_with($value, 'media:') ? self::IMAGE : $value;
            self::assertSame($value, $this->cleaner->clean($fields[$name], $value), $where . '.' . $name);
        }
    }

    /**
     * Every text of the demo is in every language it adds to the channel.
     *
     * @param array<string, Field> $fields
     * @param array<string, mixed> $values
     * @param array<string, array<string, mixed>> $translations
     */
    private function assertTranslated(array $fields, array $values, array $translations, string $where): void
    {
        $locales = self::demo()['locales'];
        self::assertNotSame([], $locales);
        self::assertSame([], array_diff(array_keys($translations), $locales), $where);

        $texts = array_filter($fields, static fn (array $field): bool => in_array($field['type'], ['text', 'textarea', 'richtext'], true));
        foreach ($locales as $locale) {
            $translated = $translations[$locale] ?? [];
            self::assertSame([], array_diff_key(array_intersect_key($values, $texts), $translated), $where . ' ' . $locale);
            $this->assertValues(array_filter($fields, SectionCatalog::isTranslatable(...)), $translated, $where . ' ' . $locale);
        }
    }

    /** @return array{locales: list<string>, theme: array<string, mixed>, zones: array<string, array<string, mixed>>, draft_zones: array<string, array<string, mixed>>, images: array<string, string>} */
    private static function demo(): array
    {
        /** @var array{sylius_fixtures: array{suites: array{default: array{fixtures: array{theme_editor_layout: array{options: array{locales: list<string>, theme: array<string, mixed>, zones: array<string, array<string, mixed>>, draft_zones: array<string, array<string, mixed>>, images: array<string, string>}}}}}}} $config */
        $config = Yaml::parseFile(dirname(__DIR__, 3) . '/config/app/fixtures/layout.yaml');

        return $config['sylius_fixtures']['suites']['default']['fixtures']['theme_editor_layout']['options'];
    }
}
