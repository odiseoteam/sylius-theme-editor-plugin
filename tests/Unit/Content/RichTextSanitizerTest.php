<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Content;

use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RichTextSanitizerTest extends TestCase
{
    #[DataProvider('provideHtml')]
    public function testItKeepsOnlyHarmlessMarkup(string $html, string $expected): void
    {
        self::assertSame($expected, (new RichTextSanitizer())->sanitize($html));
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideHtml(): iterable
    {
        yield 'plain text becomes paragraphs' => ["Hi <3 you\n\nSecond & last\nline", "<p>Hi &lt;3 you</p><p>Second &amp; last<br>\nline</p>"];
        yield 'plain text without tags' => ["One\nTwo", "<p>One<br>\nTwo</p>"];
        yield 'allowed tags stay' => ['<p>A <strong>b</strong> <em>c</em></p><ul><li>d</li></ul>', '<p>A <strong>b</strong> <em>c</em></p><ul><li>d</li></ul>'];
        yield 'attributes go' => ['<p style="color:red" onclick="x()">A</p>', '<p>A</p>'];
        yield 'scripts go with their content' => ['<p>A<script>alert(1)</script><style>p{}</style></p>', '<p>A</p>'];
        yield 'unknown tags keep their text' => ['<p><span>A</span> <font>B</font></p>', '<p>A B</p>'];
        yield 'loose text becomes a paragraph' => ['Tell <strong>your</strong> story<ul><li>a</li></ul>after', '<p>Tell <strong>your</strong> story</p><ul><li>a</li></ul><p>after</p>'];
        yield 'old tags are renamed' => ['<div>A <b>b</b> <i>c</i></div><h1>T</h1>', '<p>A <strong>b</strong> <em>c</em></p><h2>T</h2>'];
        yield 'safe links stay' => ['<p><a href="/en/x" title="t">A</a> <a href="https://example.com" target="_blank">B</a></p>', '<p><a href="/en/x">A</a> <a href="https://example.com" target="_blank" rel="noopener noreferrer">B</a></p>'];
        yield 'script links lose the link' => ['<p><a href="javascript:alert(1)">A</a> <a href=" JaVaScRiPt:x">B</a> <a>C</a></p>', '<p>A B C</p>'];
        yield 'entities are not decoded into markup' => ['<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>'];
        yield 'images and frames go' => ['<p>A<img src=x onerror=alert(1)><iframe src="//evil"></iframe></p>', '<p>A</p>'];
        yield 'only spaces is empty' => ['<p> <br></p>', ''];
        yield 'unicode survives' => ['<p>Envío rápido — ñandú 🚚</p>', '<p>Envío rápido — ñandú 🚚</p>'];
    }

    public function testItTurnsRichTextIntoPlainText(): void
    {
        self::assertSame('One Two &', (new RichTextSanitizer())->toText('<p>One</p><p><strong>Two</strong> &amp;</p>'));
    }
}
