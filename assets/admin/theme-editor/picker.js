import { h } from './dom.js';

/** A button of a menu or a list. */
export const menuItem = (editor, label, iconName, onclick, attributes = {}) => h('button', { type: 'button', class: 'te-picker-item', html: editor.icon(iconName), onclick, ...attributes }, label);

export const emptyMessage = (editor) => h('p', { class: 'te-empty p-2' }, editor.t('no_results'));

export function searchBox(editor, placeholder) {
    const input = h('input', { class: 'form-control', type: 'search', placeholder, 'aria-label': placeholder });

    return { input, box: h('div', { class: 'te-picker-search', html: editor.icon('tabler:search') }, input) };
}

/** Searchable list, grouped by category when items have one; optional live thumbnail on the right. */
export function picker(editor, items, { onPick, placeholder, previewUrl = null }) {
    const list = h('div', { class: 'te-picker-items' });
    const thumb = previewUrl ? h('iframe', { title: editor.t('preview'), tabindex: '-1', loading: 'lazy' }) : null;
    const { input, box } = searchBox(editor, placeholder);

    const showPreview = (code) => {
        const url = previewUrl.replace('__type__', code);
        if (thumb.dataset.url !== url) {
            thumb.dataset.url = url;
            thumb.src = url;
        }
    };
    const paint = () => {
        const query = input.value.trim().toLowerCase();
        const matches = items.filter((item) => item.label.toLowerCase().includes(query));
        const children = [];
        let category = null;
        for (const item of matches) {
            if (item.category && item.category !== category) {
                category = item.category;
                children.push(h('div', { class: 'te-picker-category' }, category));
            }
            children.push(h('button', { type: 'button', class: 'te-picker-item', 'data-code': item.code, html: editor.icon(item.icon) }, item.label));
        }
        list.replaceChildren(...(children.length > 0 ? children : [emptyMessage(editor)]));
        if (thumb && matches.length > 0) {
            showPreview(matches[0].code);
        }
    };

    input.addEventListener('input', paint);
    input.addEventListener('keydown', (event) => {
        if ('Enter' === event.key) {
            list.querySelector('.te-picker-item')?.click();
        }
    });
    list.addEventListener('click', (event) => {
        const item = event.target.closest('.te-picker-item');
        if (item) {
            editor.popover.close();
            onPick(item.dataset.code);
        }
    });
    if (thumb) {
        const hover = (event) => {
            const item = event.target.closest?.('.te-picker-item');
            if (item) {
                showPreview(item.dataset.code);
            }
        };
        list.addEventListener('mouseover', hover);
        list.addEventListener('focusin', hover);
    }
    paint();

    return [
        h('div', { class: 'te-picker-list' }, box, list),
        thumb && h('div', { class: 'te-picker-preview' }, h('div', { class: 'te-picker-thumb' }, thumb)),
    ];
}
