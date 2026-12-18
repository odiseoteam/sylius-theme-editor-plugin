import { h } from './dom.js';

/** The colors a scheme shows now: what the merchant chose, or its original ones. */
export function schemeColors(theme, code) {
    const scheme = theme.schemes.find((item) => item.code === code);
    if (!scheme) {
        return null;
    }

    return Object.fromEntries(scheme.fields.map(({ name, role }) => [role, theme.values[name] ?? scheme.colors[role]]));
}

/** The settings a style sets: every scheme color, and the groups that are not left out of styles. */
function styledFields(theme) {
    return [
        ...theme.schemes.flatMap((scheme) => scheme.fields.map((field) => field.name)),
        ...theme.groups.filter((group) => false !== group.styled).flatMap((group) => group.fields.map((field) => field.name)),
    ];
}

/** Replaces the look of the shop with a style: what it does not set goes back to the shop's own. */
export function applyPreset(theme, preset) {
    for (const name of styledFields(theme)) {
        delete theme.values[name];
    }
    Object.assign(theme.values, preset.values);
}

export function isApplied(theme, preset) {
    return styledFields(theme).every((name) => (theme.values[name] ?? null) === (preset.values[name] ?? null));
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
