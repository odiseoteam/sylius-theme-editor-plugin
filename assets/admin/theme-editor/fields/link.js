import { h } from '../dom.js';
import { URL_PATTERN } from '../html.js';
import { emptyMessage, menuItem } from '../picker.js';

export const LINK_ICONS = { home: 'tabler:home', product: 'tabler:tag', taxon: 'tabler:category', page: 'tabler:file-text' };

const TYPES = ['product', 'taxon', 'page'];
const REFERENCE_PATTERN = /^(home|(product|taxon|page):[\w.-]+)$/;

// The names of what stored links point to, asked once per language.
const labels = new Map();
const keyOf = (editor, value) => `${editor.language.locale}|${value}`;

function labelOf(editor, value, onReady) {
    if ('home' === value) {
        return editor.t('link_home');
    }
    const key = keyOf(editor, value);
    if (!labels.has(key)) {
        labels.set(key, '…');
        editor.api.linkLabel(value, editor.language.locale).then((label) => {
            labels.set(key, label ?? value);
            onReady(labels.get(key));
        }, () => labels.delete(key));
    }

    return labels.get(key);
}

/** A URL typed by hand, or a product, category or page picked from a search. */
export function link(context) {
    const { editor, id } = context;
    const { t, icon } = editor;
    const box = h('div', { class: 'te-link' });

    const choose = (value, label) => {
        labels.set(keyOf(editor, value), label);
        editor.popover.close();
        context.set(value);
        paint();
    };

    const openMenu = (input, type = null) => {
        const list = h('div', { class: 'te-picker-items' });
        let last = 0;
        const fill = async () => {
            const current = ++last;
            const query = URL_PATTERN.test(input.value.trim()) ? '' : input.value.trim();
            if (null === type && '' === query) {
                list.replaceChildren(
                    menuItem(editor, t('link_home'), LINK_ICONS.home, () => choose('home', t('link_home'))),
                    ...TYPES.map((kind) => menuItem(editor, t(`link_${kind}`), LINK_ICONS[kind], () => openMenu(input, kind))),
                );

                return;
            }
            const kinds = null === type ? TYPES : [type];
            const found = await Promise.all(kinds.map((kind) => editor.api.links(kind, query, editor.language.locale))).catch((error) => editor.report(error) ?? []);
            if (current !== last) {
                return;
            }
            const rows = found.flatMap((items, index) => items.map((item) => menuItem(editor, item.label, LINK_ICONS[kinds[index]], () => choose(item.value, item.label))));
            list.replaceChildren(
                ...(null === type ? [] : [menuItem(editor, t('back'), 'tabler:chevron-left', () => openMenu(input))]),
                ...(rows.length > 0 ? rows : [emptyMessage(editor)]),
            );
        };
        input.oninput = () => {
            const value = input.value.trim();
            context.set(URL_PATTERN.test(value) ? value : undefined);
            fill();
        };
        editor.popover.open(input, [h('div', { class: 'te-picker-list' }, list)], { placement: 'below', focus: false, className: 'te-popover--fill' });
        fill();
    };

    const paint = () => {
        const { value } = context;
        if ('string' === typeof value && REFERENCE_PATTERN.test(value)) {
            const label = h('span', { class: 'te-chip-label' });
            label.textContent = labelOf(editor, value, (name) => {
                label.textContent = name;
            });
            box.replaceChildren(h('div', { class: 'te-chip' },
                h('span', { class: 'te-row-icon', html: icon(LINK_ICONS[value.split(':')[0]]) }),
                label,
                h('button', {
                    type: 'button',
                    title: t('link_remove'),
                    'aria-label': t('link_remove'),
                    html: icon('tabler:x'),
                    onclick: () => {
                        context.set(undefined);
                        paint();
                        box.querySelector('input')?.focus();
                    },
                }),
            ));

            return;
        }
        const input = h('input', { id, class: 'form-control', type: 'text', placeholder: context.placeholder ?? t('link_placeholder'), autocomplete: 'off', 'data-te-opener': '' });
        if (REFERENCE_PATTERN.test(context.placeholder ?? '')) {
            input.placeholder = labelOf(editor, context.placeholder, (name) => {
                input.placeholder = name;
            });
        }
        input.value = value ?? '';
        input.addEventListener('focus', () => openMenu(input));
        input.addEventListener('keydown', (event) => 'Enter' === event.key && editor.popover.close());
        box.replaceChildren(input);
    };
    paint();

    return box;
}
