<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BlockTest extends TestCase
{
    public function testItSurvivesARoundTripThroughItsStoredForm(): void
    {
        $stored = [
            'id' => 'g1', 'type' => 'group', 'settings' => ['gap' => 16], 'translations' => ['es_ES' => ['title' => 'Columnas']], 'label' => 'Columns',
            'blocks' => [
                ['id' => 'h1', 'type' => 'heading', 'disabled' => true, 'bindings' => ['text' => 'product.name']],
            ],
        ];

        $block = Block::fromArray($stored);

        self::assertNotNull($block);
        self::assertSame($stored, $block->toArray());
        self::assertTrue($block->children[0]->disabled);
    }

    #[DataProvider('brokenTranslations')]
    public function testItSkipsTranslationsItDoesNotUnderstand(mixed $translations): void
    {
        $block = Block::fromArray(['id' => 'a', 'type' => 'heading', 'translations' => $translations]);

        self::assertSame(['id' => 'a', 'type' => 'heading'], $block?->toArray());
    }

    /** @return iterable<string, array{mixed}> */
    public static function brokenTranslations(): iterable
    {
        yield 'not a map' => ['x'];
        yield 'a language that is not a map' => [['es_ES' => 'x']];
        yield 'an empty language' => [['es_ES' => []]];
        yield 'no language' => [[['text' => 'x']]];
        yield 'no field name' => [['es_ES' => ['x']]];
    }

    public function testItSkipsWhatIsNotABlock(): void
    {
        $blocks = Block::listFromArray([
            'nope',
            ['id' => 'a'],
            ['id' => 'b', 'type' => 'heading', 'settings' => 'x', 'bindings' => ['text' => 3], 'blocks' => 'x'],
        ]);

        self::assertCount(1, $blocks);
        self::assertSame(['id' => 'b', 'type' => 'heading'], $blocks[0]->toArray());
    }
}
