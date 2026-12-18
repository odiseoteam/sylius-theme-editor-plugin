<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use PHPUnit\Framework\TestCase;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class FieldCleanerTest extends TestCase
{
    public function testASchemeMustBeOneOfTheConfiguredOnes(): void
    {
        $cleaner = new FieldCleaner(new RichTextSanitizer());

        self::assertSame('dark', $cleaner->clean(CatalogFactory::SCHEME_FIELD, 'dark'));
        self::assertNull($cleaner->clean(CatalogFactory::SCHEME_FIELD, 'gone'));
        self::assertNull($cleaner->clean(CatalogFactory::SCHEME_FIELD, 'dark"><script>'));
        self::assertNull($cleaner->clean(CatalogFactory::SCHEME_FIELD, ['dark']));
    }
}
