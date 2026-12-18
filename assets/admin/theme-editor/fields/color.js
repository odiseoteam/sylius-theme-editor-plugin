import { h } from '../dom.js';

const PATTERN = /^#[0-9a-f]{6}$/i;

export function color(context) {
    const { editor, id, field, placeholder } = context;
    const swatch = h('input', { type: 'color', 'aria-label': field.label });
    const hex = h('input', { id, class: 'form-control', type: 'text', placeholder: placeholder ?? editor.t('color_placeholder'), maxlength: 7, spellcheck: 'false' });
    const clear = h('button', { type: 'button', class: 'te-icon-btn', title: editor.t('clear_color'), 'aria-label': editor.t('clear_color'), html: editor.icon('tabler:x') });
    const box = h('div', { class: 'te-color' }, swatch, hex, clear);
    const paint = () => {
        const { value } = context;
        box.classList.toggle('is-empty', !value);
        swatch.value = context.current ?? '#ffffff';
        if (document.activeElement !== hex) {
            hex.value = value ?? '';
        }
        clear.hidden = !value;
    };
    const change = (value) => {
        context.set(value);
        paint();
    };
    swatch.addEventListener('input', () => change(swatch.value));
    hex.addEventListener('input', () => {
        if ('' === hex.value || PATTERN.test(hex.value)) {
            change(hex.value.toLowerCase());
        }
    });
    clear.addEventListener('click', () => change(undefined));
    paint();

    return box;
}
