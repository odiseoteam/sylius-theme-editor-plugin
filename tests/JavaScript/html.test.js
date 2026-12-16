import { describe, expect, it } from 'vitest';
import { cleanHtml, plainText } from '../../assets/admin/theme-editor/html.js';

// The cases of RichTextSanitizerTest: what the editor shows has to be what the server stores.
describe('rich text', () => {
    it.each([
        ['allowed tags stay', '<p>A <strong>b</strong> <em>c</em></p><ul><li>d</li></ul>', '<p>A <strong>b</strong> <em>c</em></p><ul><li>d</li></ul>'],
        ['attributes go', '<p style="color:red" onclick="x()">A</p>', '<p>A</p>'],
        ['scripts go with their content', '<p>A<script>alert(1)</script><style>p{}</style></p>', '<p>A</p>'],
        ['unknown tags keep their text', '<p><span>A</span> <font>B</font></p>', '<p>A B</p>'],
        ['loose text becomes a paragraph', 'Tell <strong>your</strong> story<ul><li>a</li></ul>after', '<p>Tell <strong>your</strong> story</p><ul><li>a</li></ul><p>after</p>'],
        ['old tags are renamed', '<div>A <b>b</b> <i>c</i></div><h1>T</h1>', '<p>A <strong>b</strong> <em>c</em></p><h2>T</h2>'],
        ['safe links stay', '<p><a href="/en/x" title="t">A</a> <a href="https://example.com" target="_blank">B</a></p>', '<p><a href="/en/x">A</a> <a href="https://example.com" target="_blank" rel="noopener noreferrer">B</a></p>'],
        ['script links lose the link', '<p><a href="javascript:alert(1)">A</a> <a>C</a></p>', '<p>A C</p>'],
        ['entities are not decoded into markup', '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>'],
        ['only spaces is empty', '<p> <br></p>', ''],
    ])('%s', (name, html, expected) => {
        expect(cleanHtml(html)).toBe(expected);
    });

    it('gives the text of a fragment in one line', () => {
        expect(plainText('<p>One</p>\n<p><b>Two</b> &amp; three</p>')).toBe('One Two & three');
    });
});
