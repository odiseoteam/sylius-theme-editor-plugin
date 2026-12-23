<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** @param array<string, array<string, mixed>> $expected */
    #[DataProvider('translations')]
    public function testItCleansTheTextsOfEachLanguage(mixed $sent, array $expected): void
    {
        $fields = [
            'title' => ['label' => 'Title', 'type' => 'text'],
            'body' => ['label' => 'Body', 'type' => 'richtext'],
            'link' => ['label' => 'Link', 'type' => 'link'],
            'fixed' => ['label' => 'Fixed', 'type' => 'text', 'translatable' => false],
            'scheme' => CatalogFactory::SCHEME_FIELD,
        ];

        self::assertSame($expected, (new FieldCleaner(new RichTextSanitizer()))->translations($fields, $sent));
    }

    /** @return iterable<string, array{mixed, array<string, array<string, mixed>>}> */
    public static function translations(): iterable
    {
        yield 'a text' => [['es_ES' => ['title' => ' Hola ']], ['es_ES' => ['title' => 'Hola']]];
        yield 'the default language' => [['en_US' => ['title' => 'Hello']], ['en_US' => ['title' => 'Hello']]];
        yield 'an empty text' => [['es_ES' => ['title' => '']], []];
        yield 'an empty language' => [['es_ES' => []], []];
        yield 'rich text with code' => [['es_ES' => ['body' => '<p onclick="x">Hola</p>']], ['es_ES' => ['body' => '<p>Hola</p>']]];
        yield 'an address that runs code' => [['es_ES' => ['link' => 'javascript:x']], []];
        yield 'design' => [['es_ES' => ['scheme' => 'dark']], []];
        yield 'a text that is the same in every language' => [['es_ES' => ['fixed' => 'x']], []];
        yield 'a field that does not exist' => [['es_ES' => ['gone' => 'x']], []];
        yield 'several languages' => [['fr_FR' => ['title' => 'Salut'], 'es' => ['title' => 'Hola']], ['fr_FR' => ['title' => 'Salut'], 'es' => ['title' => 'Hola']]];
        yield 'not a language' => [['../x' => ['title' => 'x'], 3 => ['title' => 'x'], '' => ['title' => 'x']], []];
        yield 'not a map' => ['x', []];
        yield 'a language that is not a map' => [['es_ES' => 'x'], []];
        yield 'nothing' => [null, []];
    }
}
