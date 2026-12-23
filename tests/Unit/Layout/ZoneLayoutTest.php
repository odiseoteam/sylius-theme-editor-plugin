<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
use PHPUnit\Framework\TestCase;

final class ZoneLayoutTest extends TestCase
{
    public function testItSurvivesARoundTripThroughItsStoredForm(): void
    {
        $document = [
            'order' => ['hero_1', 'banner', 'deals'],
            'sections' => [
                'deals' => ['settings' => ['title' => 'Deals'], 'props' => ['limit' => 2], 'translations' => ['es_ES' => ['title' => 'Ofertas']]],
                'banner' => ['disabled' => true],
                'hero_1' => ['type' => 'hero', 'settings' => ['full_width' => false], 'label' => 'Summer', 'blocks' => [['id' => 'h', 'type' => 'heading']]],
            ],
        ];

        $layout = ZoneLayout::fromDocument($document);

        self::assertSame($document, $layout->toDocument());
        self::assertTrue($layout->sections['banner']->disabled);
        self::assertSame('Summer', $layout->sections['hero_1']->label);
        self::assertSame('h', $layout->sections['hero_1']->blocks[0]->id);
    }

    public function testUnchangedSectionsAreNotStored(): void
    {
        $layout = new ZoneLayout([], ['banner' => new SectionOverride('banner')]);

        self::assertSame([], $layout->toDocument());
    }

    public function testItSkipsWhatItDoesNotUnderstand(): void
    {
        $layout = ZoneLayout::fromDocument(['order' => ['a', 3, null], 'sections' => ['a' => 'x', 'b' => ['settings' => 'x', 'type' => 5]], 'later' => true]);

        self::assertSame(['a'], $layout->order);
        self::assertSame(['b'], array_keys($layout->sections));
        self::assertNull($layout->sections['b']->type);
    }
}
