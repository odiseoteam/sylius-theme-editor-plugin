export const URL_PATTERN = /^(https?:\/\/|\/|#|mailto:|tel:)/i;

// The same short list of tags the server keeps.
const ALLOWED = new Set(['P', 'BR', 'STRONG', 'EM', 'U', 'S', 'A', 'UL', 'OL', 'LI', 'H2', 'H3', 'H4', 'BLOCKQUOTE']);
const RENAMED = { B: 'STRONG', I: 'EM', DIV: 'P', H1: 'H2', H5: 'H4', H6: 'H4', STRIKE: 'S', DEL: 'S' };
const DROPPED = new Set(['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'TEMPLATE', 'NOSCRIPT', 'SVG', 'MATH', 'FORM']);
const INLINE = new Set(['BR', 'STRONG', 'EM', 'U', 'S', 'A']);
const ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' };

const parse = (html) => new DOMParser().parseFromString(String(html), 'text/html').body;
const tagOf = (element) => RENAMED[element.tagName] ?? element.tagName;

export const escapeHtml = (text) => text.replace(/[&<>"]/g, (char) => ENTITIES[char]);

export function plainText(html) {
    const body = parse(html);
    // Two paragraphs are two words, with or without a space between their tags.
    body.querySelectorAll('p, li, br, h2, h3, h4').forEach((element) => element.after(' '));

    return body.textContent.replace(/\s+/g, ' ').trim();
}

/** Rich text as the server will store it: a few tags, links with a safe href, nothing else. */
export function cleanHtml(html) {
    const body = parse(html);
    if ('' === body.textContent.trim()) {
        return '';
    }

    let result = '';
    let loose = '';
    for (const child of body.childNodes) {
        if (Node.TEXT_NODE === child.nodeType || (Node.ELEMENT_NODE === child.nodeType && INLINE.has(tagOf(child)))) {
            loose += renderNode(child);
        } else {
            result += paragraph(loose) + renderNode(child);
            loose = '';
        }
    }

    return result + paragraph(loose);
}

function paragraph(inline) {
    const text = inline.replace(/^(\s|<br>)+|(\s|<br>)+$/g, '');

    return '' === text ? '' : `<p>${text}</p>`;
}

function renderNode(node) {
    if (Node.TEXT_NODE === node.nodeType) {
        return escapeHtml(node.nodeValue);
    }
    if (Node.ELEMENT_NODE !== node.nodeType || DROPPED.has(node.tagName)) {
        return '';
    }

    const tag = tagOf(node);
    if ('BR' === tag) {
        return '<br>';
    }
    const inner = [...node.childNodes].map(renderNode).join('');
    if (!ALLOWED.has(tag)) {
        return inner;
    }

    return 'A' === tag ? renderLink(node, inner) : `<${tag.toLowerCase()}>${inner}</${tag.toLowerCase()}>`;
}

function renderLink(node, inner) {
    const href = (node.getAttribute('href') ?? '').trim();
    if (!URL_PATTERN.test(href)) {
        return inner;
    }
    const target = '_blank' === node.getAttribute('target') ? ' target="_blank" rel="noopener noreferrer"' : '';

    return `<a href="${escapeHtml(href)}"${target}>${inner}</a>`;
}
