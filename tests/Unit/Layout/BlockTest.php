<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use PHPUnit\Framework\TestCase;

final class BlockTest extends TestCase
{
    public function testItSurvivesARoundTripThroughItsStoredForm(): void
    {
        $stored = [
            'id' => 'g1', 'type' => 'group', 'settings' => ['gap' => 16], 'label' => 'Columns',
            'blocks' => [
                ['id' => 'h1', 'type' => 'heading', 'disabled' => true, 'bindings' => ['text' => 'product.name']],
            ],
        ];

        $block = Block::fromArray($stored);

        self::assertNotNull($block);
        self::assertSame($stored, $block->toArray());
        self::assertTrue($block->children[0]->disabled);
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
