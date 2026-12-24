<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Assistant\RequestException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ValueChecker;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** @phpstan-import-type Field from SectionCatalog */
final class ValueCheckerTest extends TestCase
{
    /** @param Field $field */
    #[DataProvider('provideAccepted')]
    public function testAccepted(array $field, mixed $value, mixed $stored): void
    {
        self::assertSame($stored, self::checker()->check($field, $value));
        self::assertSame($stored, (new FieldCleaner(new RichTextSanitizer()))->clean($field, $stored), 'What is accepted has to be stored as it is.');
    }

    /** @return iterable<string, array{Field, mixed, mixed}> */
    public static function provideAccepted(): iterable
    {
        yield 'text' => [self::field('text'), ' New season ', 'New season'];
        yield 'textarea' => [self::field('textarea'), "One\nTwo", "One\nTwo"];
        yield 'rich text' => [self::field('richtext'), '<p>Hi <b>you</b></p>', '<p>Hi <strong>you</strong></p>'];
        yield 'range' => [self::field('range', ['min' => 0, 'max' => 24]), 24, 24];
        yield 'number as text' => [self::field('number', ['min' => 1]), '4', 4];
        yield 'toggle' => [self::field('toggle'), false, false];
        yield 'segmented' => [self::field('segmented', ['options' => ['small' => 'Small', 'large' => 'Large']]), 'large', 'large'];
        yield 'option that is a number' => [self::field('select', ['options' => ['2' => 'Two', '3' => 'Three']]), 2, '2'];
        yield 'color' => [self::field('color'), '#FF0000', '#ff0000'];
        yield 'image' => [self::field('image'), '/media/theme-editor/a.png', '/media/theme-editor/a.png'];
        yield 'link to a product' => [self::field('link'), 'product:MUG', 'product:MUG'];
        yield 'link to the home page' => [self::field('link'), 'home', 'home'];
        yield 'link out' => [self::field('link'), 'https://example.com', 'https://example.com'];
        yield 'url' => [self::field('url'), '/en_US/', '/en_US/'];
        yield 'nothing' => [self::field('text'), '  ', null];
        yield 'null' => [self::field('range'), null, null];
    }

    /** @param Field $field */
    #[DataProvider('provideRefused')]
    public function testRefused(array $field, mixed $value, string $message): void
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionMessage($message);

        self::checker()->check($field, $value);
    }

    /** @return iterable<string, array{Field, mixed, string}> */
    public static function provideRefused(): iterable
    {
        yield 'text' => [self::field('text'), 12, 'It has to be a text.'];
        yield 'too long' => [self::field('text'), str_repeat('a', 256), 'It is too long: 255 characters at most.'];
        yield 'textarea too long' => [self::field('textarea'), str_repeat('a', 2001), 'It is too long: 2000 characters at most.'];
        yield 'rich text too long' => [self::field('richtext'), str_repeat('a', 20001), 'It is too long: 20000 characters at most, with its tags.'];
        yield 'rich text too long once it is clean' => [self::field('richtext'), str_repeat("a\n\n", 6000), 'It is too long: 20000 characters at most, with its tags.'];
        yield 'above the range' => [self::field('range', ['min' => 0, 'max' => 24]), 25, 'It has to be a whole number from 0 to 24.'];
        yield 'below the minimum' => [self::field('number', ['min' => 1]), 0, 'It has to be a whole number, 1 or more.'];
        yield 'fraction' => [self::field('range', ['min' => 0, 'max' => 24]), 4.5, 'It has to be a whole number from 0 to 24.'];
        yield 'no number' => [self::field('number'), 'many', 'It has to be a whole number.'];
        yield 'toggle' => [self::field('toggle'), 'yes', 'It has to be true or false.'];
        yield 'option' => [self::field('segmented', ['options' => ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large']]), 'huge', '"huge" is not an option. Use one of: small, medium, large.'];
        yield 'option of another type' => [self::field('select', ['options' => ['small' => 'Small']]), ['small'], 'That is not an option. Use one of: small.'];
        yield 'color' => [self::field('color'), 'red', 'It has to be a color such as #1a2b3c.'];
        yield 'image' => [self::field('image'), 'mug.png', 'It has to be the address of an image, starting with / or https://.'];
        yield 'link' => [self::field('link'), 'javascript:alert(1)', 'It has to be home, product:CODE, taxon:CODE, page:CODE, or an address starting with /, #, https://, mailto: or tel:.'];
        yield 'link to nothing' => [self::field('link'), 'product:NOPE', 'There is no product with the code "NOPE".'];
        yield 'url' => [self::field('url'), 'example.com', 'It has to be an address starting with /, # or https://.'];
        yield 'rich text with nothing allowed' => [self::field('richtext'), '<script>alert(1)</script>', 'Nothing is left of it: only text and simple formatting are allowed.'];
    }

    /**
     * @param array{min?: int, max?: int, options?: array<int|string, string>} $more
     *
     * @return Field
     */
    private static function field(string $type, array $more = []): array
    {
        /** @var Field $field */
        $field = ['label' => 'Field', 'type' => $type] + $more;

        return $field;
    }

    private static function checker(): ValueChecker
    {
        return new ValueChecker(new FieldCleaner(new RichTextSanitizer()), static fn (string $reference): bool => 'product:NOPE' !== $reference);
    }
}
