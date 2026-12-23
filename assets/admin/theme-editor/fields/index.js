import { h } from '../dom.js';
import { bindable } from './bindable.js';
import { color } from './color.js';
import { image } from './image.js';
import { link } from './link.js';
import { number, range, segmented, select, text, toggle } from './basic.js';
import { richText } from './rich-text.js';
import { scheme } from './scheme.js';

// A control per field type. Each gets { editor, id, field, value, placeholder, current, set } and
// returns its element; `inline` ones sit next to their label, `unlabelled` ones name themselves.
const CONTROLS = {
    text: { render: text },
    textarea: { render: text },
    url: { render: text },
    richtext: { render: richText },
    image: { render: image, unlabelled: true },
    link: { render: link },
    number: { render: number, inline: true },
    range: { render: range, inline: true },
    select: { render: select, inline: true },
    segmented: { render: segmented, inline: true, unlabelled: true },
    toggle: { render: toggle, inline: true },
    color: { render: color, inline: true },
    color_scheme: { render: scheme, unlabelled: true },
    font: { render: select, inline: true },
};
const BINDABLE = ['text', 'textarea', 'richtext'];

let sequence = 0;

/**
 * The control of a field. It writes straight into `values` and calls `onChange`.
 *
 * @param inheritedFrom the language whose value an empty field shows, when it is another one
 */
export function fieldControl(editor, field, values, defaults, onChange, bindings = null, inheritedFrom = null) {
    if ('header' === field.type) {
        return h('h4', { class: 'te-field-header' }, field.label);
    }
    if (bindings && BINDABLE.includes(field.type)) {
        return bindable(editor, field, bindings, onChange, () => fieldControl(editor, field, values, defaults, onChange));
    }
    const control = CONTROLS[field.type];
    if (!control) {
        return h('div', {});
    }

    const id = `te-field-${++sequence}`;
    const fallback = defaults[field.name] ?? null;
    const element = control.render({
        editor,
        id,
        field,
        placeholder: null === fallback ? null : String(fallback),
        inherited: inheritedFrom && editor.t('empty_same_as_language').replace('{language}', inheritedFrom),
        get value() {
            return values[field.name];
        },
        get current() {
            return values[field.name] ?? fallback ?? field.default;
        },
        set(value) {
            if (undefined === value || '' === value || null === value) {
                delete values[field.name];
            } else {
                values[field.name] = value;
            }
            onChange();
        },
    });

    return h('div', { class: `te-field${control.inline ? ' te-field--inline' : ''}` },
        h('label', { for: control.unlabelled ? null : id }, field.label),
        element,
        hint(editor, field, fallback, inheritedFrom),
    );
}

function hint(editor, field, fallback, inheritedFrom) {
    // An image says it itself, next to the one it shows.
    if (inheritedFrom && 'image' !== field.type) {
        return h('div', { class: 'te-hint' }, editor.t('empty_same_as_language').replace('{language}', inheritedFrom));
    }

    return !inheritedFrom && ['text', 'textarea', 'url'].includes(field.type) && null !== fallback && h('div', { class: 'te-hint' }, editor.t('empty_uses_original'));
}
