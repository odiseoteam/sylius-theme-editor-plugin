import { h } from '../dom.js';
import { schemeColors, schemeSample } from '../theme.js';

/** The color scheme of a section: none, or one of the theme's, each shown with its colors. */
export function scheme(context) {
    const { editor, field } = context;
    const { theme } = editor.state;
    const option = (value, label, sample) => h('button', { type: 'button', role: 'radio', class: 'te-scheme-option', 'data-value': value, title: label },
        sample ?? h('span', { class: 'te-scheme-sample is-none', 'aria-hidden': 'true' }),
        h('span', {}, label));

    const group = h('div', { class: 'te-scheme-options', role: 'radiogroup', 'aria-label': field.label },
        option('', editor.t('scheme_none')),
        ...Object.entries(field.options).map(([code, label]) => {
            const colors = schemeColors(theme, code);

            return colors && option(code, label, schemeSample(colors));
        }).filter(Boolean),
    );
    const paint = () => group.querySelectorAll('[role="radio"]').forEach((button) => {
        const active = button.dataset.value === (context.value ?? '');
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-checked', String(active));
    });
    group.addEventListener('click', (event) => {
        const button = event.target.closest('[role="radio"]');
        if (button) {
            context.set(button.dataset.value || undefined);
            paint();
        }
    });
    paint();

    return group;
}
