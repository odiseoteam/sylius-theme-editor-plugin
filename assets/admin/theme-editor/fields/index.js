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
// Something is always chosen: they need a way back to the common value.
const NEVER_EMPTY = ['select', 'segmented', 'toggle', 'font'];

let sequence = 0;

/**
 * The control of a field. It writes straight into `values` and calls `onChange`.
 *
 * @param inherited in another language, what tells where the value of an empty field comes from
 */
export function fieldControl(editor, field, values, defaults, onChange, bindings = null, inherited = null) {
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
        inherited,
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
        inherited && NEVER_EMPTY.includes(field.type)
            ? h('button', { type: 'button', class: 'te-reset', onclick: () => reset(editor, field, values, onChange) }, editor.t('use_common_value'))
            : hint(editor, field, fallback, inherited),
    );
}

function reset(editor, field, values, onChange) {
    delete values[field.name];
    onChange();
    editor.inspector.render();
}

function hint(editor, field, fallback, inherited) {
    if (null === fallback) {
        return null;
    }
    if (inherited) {
        // An image says it itself, next to the one it shows.
        return 'image' !== field.type && h('div', { class: 'te-hint' }, inherited);
    }

    return ['text', 'textarea', 'url'].includes(field.type) && h('div', { class: 'te-hint' }, editor.t('empty_uses_original'));
}
