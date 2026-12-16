import { h } from '../dom.js';

const firstOption = (field) => Object.keys(field.options)[0];

export function text(context) {
    const { editor, id, field, placeholder } = context;
    const multiline = 'textarea' === field.type;
    const input = h(multiline ? 'textarea' : 'input', {
        id,
        class: 'form-control',
        rows: multiline ? 4 : null,
        type: multiline ? null : 'text',
        placeholder: placeholder ?? ('url' === field.type ? editor.t('url_placeholder') : null),
        oninput: () => context.set(input.value),
    });
    input.value = context.value ?? '';

    return input;
}

const toNumber = (input) => ('' === input.value ? undefined : Number(input.value));

export function number(context) {
    const { id, field, placeholder } = context;
    const input = h('input', { id, class: 'form-control', type: 'number', min: field.min, max: field.max, placeholder, oninput: () => context.set(toNumber(input)) });
    input.value = context.value ?? '';

    return input;
}

export function range(context) {
    const { id, field, placeholder } = context;
    const limits = { min: field.min, max: field.max, step: field.step ?? 1 };
    const slider = h('input', { type: 'range', ...limits, 'aria-label': field.label });
    const input = h('input', { id, class: 'form-control', type: 'number', ...limits, placeholder: placeholder ?? '–' });
    slider.value = context.current ?? field.min;
    input.value = context.value ?? '';
    slider.addEventListener('input', () => {
        input.value = slider.value;
        context.set(Number(slider.value));
    });
    input.addEventListener('input', () => {
        if ('' !== input.value) {
            slider.value = input.value;
        }
        context.set(toNumber(input));
    });

    return h('div', { class: 'te-range' }, slider, h('div', { class: 'input-group input-group-sm' }, input, field.unit && h('span', { class: 'input-group-text' }, field.unit)));
}

export function select(context) {
    const { id, field } = context;
    const element = h('select', { id, class: 'form-select', onchange: () => context.set(element.value) },
        ...Object.entries(field.options).map(([value, label]) => h('option', { value }, label)));
    element.value = context.current ?? firstOption(field);

    return element;
}

export function segmented(context) {
    const { field } = context;
    const group = h('div', { class: 'te-segmented', role: 'radiogroup', 'aria-label': field.label },
        ...Object.entries(field.options).map(([value, label]) => h('button', { type: 'button', role: 'radio', 'data-value': value, title: label }, label)));
    const paint = () => group.querySelectorAll('button').forEach((button) => {
        const active = button.dataset.value === (context.current ?? firstOption(field));
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-checked', String(active));
    });
    group.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (button) {
            context.set(button.dataset.value);
            paint();
        }
    });
    paint();

    return group;
}

export function toggle(context) {
    const input = h('input', { id: context.id, class: 'form-check-input', type: 'checkbox', role: 'switch', onchange: () => context.set(input.checked) });
    input.checked = true === context.current;

    return h('div', { class: 'form-check form-switch m-0 d-flex justify-content-end' }, input);
}
