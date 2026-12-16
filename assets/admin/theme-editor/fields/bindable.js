import { h } from '../dom.js';
import { picker } from '../picker.js';

/** A text field that can show data of the page instead of fixed content. */
export function bindable(editor, field, bindings, onChange, renderControl) {
    const { t, icon } = editor;
    const sources = editor.state.sources.flatMap((source) => source.fields.map((item) => ({ code: item.name, label: item.label, icon: 'tabler:database', category: source.label })));
    const change = (binding) => {
        if (binding) {
            bindings[field.name] = binding;
        } else {
            delete bindings[field.name];
        }
        onChange();
        editor.render();
    };
    const connect = h('button', {
        type: 'button',
        class: 'te-icon-btn te-bind-btn',
        'data-te-opener': '',
        title: t('connect_source'),
        'aria-label': t('connect_source'),
        html: icon('tabler:database'),
        onclick: () => editor.popover.toggle(connect, () => picker(editor, sources, { placeholder: t('search_resource'), onPick: change }), { placement: 'bottom-end' }),
    });

    const bound = bindings[field.name];
    if (!bound) {
        const control = renderControl();
        control.querySelector('label').after(connect);
        control.classList.add('te-field--bindable');

        return control;
    }

    const source = sources.find((item) => item.code === bound);

    return h('div', { class: 'te-field te-field--bindable' },
        h('label', {}, field.label),
        connect,
        h('div', { class: 'te-chip' },
            h('span', { class: 'te-row-icon', html: icon('tabler:database') }),
            h('span', { class: 'te-chip-label' }, source ? `${source.category} · ${source.label}` : bound),
            h('button', { type: 'button', title: t('disconnect_source'), 'aria-label': t('disconnect_source'), html: icon('tabler:x'), onclick: () => change(null) }),
        ),
    );
}
