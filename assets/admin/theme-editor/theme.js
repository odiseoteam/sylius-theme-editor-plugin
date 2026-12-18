import { h } from './dom.js';

/** The colors a scheme shows now: what the merchant chose, or its original ones. */
export function schemeColors(theme, code) {
    const scheme = theme.schemes.find((item) => item.code === code);
    if (!scheme) {
        return null;
    }

    return Object.fromEntries(scheme.fields.map(({ name, role }) => [role, theme.values[name] ?? scheme.colors[role]]));
}

/** A small square of a scheme: its background, its text and, as a dot, its buttons. */
export function schemeSample(colors) {
    const sample = h('span', { class: 'te-scheme-sample', 'aria-hidden': 'true' }, 'Aa', h('i', {}));
    paintSample(sample, colors);

    return sample;
}

export function paintSample(sample, { background, text, primary }) {
    sample.style.background = background;
    sample.style.color = text;
    sample.lastChild.style.background = primary;
}
