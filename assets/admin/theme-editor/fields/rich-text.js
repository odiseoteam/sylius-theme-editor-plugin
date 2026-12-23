import { h } from '../dom.js';
import { cleanHtml, plainText, URL_PATTERN } from '../html.js';

export function richText(context) {
    const { editor: { t, icon }, id, field, placeholder } = context;
    const area = h('div', { id, class: 'te-rich-editor', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': field.label, 'data-placeholder': placeholder && plainText(placeholder) });
    area.innerHTML = cleanHtml(context.value ?? '');
    // Not :empty: browsers leave a paragraph behind.
    const markEmpty = (html) => area.classList.toggle('is-empty', '' === html);
    markEmpty(area.innerHTML);
    const sync = () => {
        const html = cleanHtml(area.innerHTML);
        markEmpty(html);
        context.set(html);
    };
    const run = (command, value = null) => {
        area.focus();
        document.execCommand(command, false, value);
        sync();
    };
    const iconButton = (name, iconName, onclick) => h('button', { type: 'button', class: 'te-icon-btn', title: t(name), 'aria-label': t(name), html: icon(iconName), onclick });

    // The link is typed in a row of its own: the selection is kept while the input has the focus.
    let range = null;
    const url = h('input', { class: 'form-control', type: 'text', placeholder: t('url_placeholder'), 'aria-label': t('link') });
    const applyLink = () => {
        linkRow.hidden = true;
        if (!range) {
            return;
        }
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
        run(URL_PATTERN.test(url.value.trim()) ? 'createLink' : 'unlink', url.value.trim());
    };
    const linkRow = h('div', { class: 'te-rich-link', hidden: true }, url, iconButton('done', 'tabler:check', applyLink));
    const editLink = () => {
        const selection = window.getSelection();
        range = selection.rangeCount > 0 && area.contains(selection.anchorNode) ? selection.getRangeAt(0).cloneRange() : null;
        url.value = selection.anchorNode?.parentElement?.closest('a')?.getAttribute('href') ?? '';
        linkRow.hidden = false;
        url.focus();
    };
    url.addEventListener('keydown', (event) => {
        if ('Enter' === event.key) {
            event.preventDefault();
            applyLink();
        } else if ('Escape' === event.key) {
            event.stopPropagation();
            linkRow.hidden = true;
        }
    });

    const toolbar = h('div', { class: 'te-rich-toolbar', role: 'toolbar' },
        iconButton('bold', 'tabler:bold', () => run('bold')),
        iconButton('italic', 'tabler:italic', () => run('italic')),
        iconButton('underline', 'tabler:underline', () => run('underline')),
        iconButton('link', 'tabler:link', editLink),
        iconButton('subheading', 'tabler:h-2', () => run('formatBlock', 'H3' === document.queryCommandValue('formatBlock').toUpperCase() ? 'P' : 'H3')),
        iconButton('bullet_list', 'tabler:list', () => run('insertUnorderedList')),
        iconButton('numbered_list', 'tabler:list-numbers', () => run('insertOrderedList')),
        iconButton('clear_format', 'tabler:clear-formatting', () => {
            run('removeFormat');
            run('formatBlock', 'P');
        }),
    );
    // The default action of mousedown would take the selection away from the text.
    toolbar.addEventListener('mousedown', (event) => event.preventDefault());

    area.addEventListener('focus', () => document.execCommand('defaultParagraphSeparator', false, 'p'));
    area.addEventListener('input', sync);
    area.addEventListener('paste', (event) => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });

    return h('div', { class: 'te-rich' }, toolbar, linkRow, area);
}
