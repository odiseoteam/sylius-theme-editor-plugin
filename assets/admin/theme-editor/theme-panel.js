import { h } from './dom.js';
import { fieldControl } from './fields/index.js';
import { paintSample, schemeColors, schemeSample } from './theme.js';

const SCHEMES = 'schemes';

// Drawn by the header and the footer, not by the theme styles: those hooks are rendered again.
const IN_HEADER_AND_FOOTER = ['logo', 'logo_width'];

function accordion(editor, code, head, body) {
    const open = editor.ui.openTheme.has(code);

    return h('section', { class: 'te-accordion' },
        h('button', { type: 'button', class: 'te-accordion-head', 'data-action': 'theme-group', 'data-group': code, 'aria-expanded': String(open) },
            head,
            h('span', { class: 'te-row-icon', html: editor.icon(open ? 'tabler:chevron-down' : 'tabler:chevron-right') }),
        ),
        open && h('div', { class: 'te-accordion-body' }, ...body()),
    );
}

const change = (editor, name, after = () => {}) => () => {
    const hooks = IN_HEADER_AND_FOOTER.includes(name)
        ? editor.state.groups.filter((group) => 'template' !== group.code).map((group) => group.hook)
        : [];
    editor.commit(hooks, { tag: `theme:${name}`, sidebar: false, inspector: false });
    after();
};

function schemes(editor) {
    const { theme } = editor.state;

    return accordion(editor, SCHEMES, h('span', {}, editor.t('color_schemes')), () => theme.schemes.map((scheme) => {
        const code = `${SCHEMES}:${scheme.code}`;
        const open = editor.ui.openTheme.has(code);
        const sample = schemeSample(schemeColors(theme, scheme.code));
        const defaults = Object.fromEntries(scheme.fields.map(({ name, role }) => [name, scheme.colors[role]]));

        return h('div', { class: `te-scheme-card${open ? ' is-open' : ''}` },
            h('button', { type: 'button', class: 'te-scheme-head', 'data-action': 'theme-group', 'data-group': code, 'aria-expanded': String(open) },
                sample,
                h('span', {}, scheme.label),
                h('span', { class: 'te-row-icon', html: editor.icon(open ? 'tabler:chevron-down' : 'tabler:chevron-right') }),
            ),
            open && h('div', { class: 'te-scheme-body' }, ...scheme.fields.map((field) => fieldControl(editor, field, theme.values, defaults,
                change(editor, field.name, () => paintSample(sample, schemeColors(theme, scheme.code)))))),
        );
    }));
}

/** The theme settings tab: color schemes, then the groups of the configuration. */
export function themePanel(editor) {
    const { theme } = editor.state;

    return [
        h('h2', { class: 'te-panel-title' }, editor.t('theme_settings')),
        theme.schemes.length > 0 && schemes(editor),
        ...theme.groups.map((group) => accordion(editor, group.code, h('span', {}, group.label),
            () => group.fields.map((field) => fieldControl(editor, field, theme.values, {}, change(editor, field.name))))),
    ].filter(Boolean);
}
