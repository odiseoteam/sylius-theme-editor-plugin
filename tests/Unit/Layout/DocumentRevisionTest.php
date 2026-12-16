<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use PHPUnit\Framework\TestCase;

final class DocumentRevisionTest extends TestCase
{
    public function testKeyOrderDoesNotChangeTheRevision(): void
    {
        // MySQL gives the keys of a JSON column back in an order of its own.
        self::assertSame(
            DocumentRevision::of(['order' => ['a'], 'sections' => ['a' => ['type' => 'hero', 'label' => 'Ñandú']]]),
            DocumentRevision::of(['sections' => ['a' => ['label' => 'Ñandú', 'type' => 'hero']], 'order' => ['a']]),
        );
    }

    public function testListOrderDoes(): void
    {
        self::assertNotSame(DocumentRevision::of(['order' => ['a', 'b']]), DocumentRevision::of(['order' => ['b', 'a']]));
    }

    public function testAnEmptyDocumentHasNoRevision(): void
    {
        self::assertSame('', DocumentRevision::of([]));
    }
}
