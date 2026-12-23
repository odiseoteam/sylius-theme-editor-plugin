import { h } from './dom.js';
import { fieldControl } from './fields/index.js';
import { defaultsOf, editableFields, isDefault, valuesOf } from './locales.js';
import { menuItem } from './picker.js';
import { displayName, find, isCore } from './tree.js';

/** The right column: the settings of the selected section or block. */
export class Inspector {
    constructor(editor) {
        this.editor = editor;
        this.element = editor.els.inspector;
        this.renaming = false;
    }

    render() {
        const { editor } = this;
        const entry = 'sections' === editor.ui.tab && editor.ui.selected ? find(editor.state, editor.ui.selected) : null;
        editor.root.classList.toggle('has-inspector', null !== entry);
        this.element.hidden = null === entry;
        if (!entry) {
            this.element.replaceChildren();

            return;
        }

        const { node } = entry;
        const { t, icon } = editor;
        const controls = this.#controls(entry);
        const title = this.renaming ? this.#nameInput(node) : h('span', { class: 'te-inspector-title', title: displayName(node) }, displayName(node));

        this.element.replaceChildren(
            h('div', { class: 'te-inspector-head' },
                h('span', { class: 'te-row-icon', html: editor.nodeIcon(node) }),
                title,
                h('button', { type: 'button', class: 'te-icon-btn', 'data-te-opener': '', title: t('more'), 'aria-label': t('more'), 'aria-haspopup': 'true', html: icon('tabler:dots'), onclick: (event) => editor.popover.toggle(event.currentTarget, () => this.#menu(node), { placement: 'bottom-end', className: 'te-menu' }) }),
                h('button', { type: 'button', class: 'te-icon-btn', title: t('close'), 'aria-label': t('close'), html: icon('tabler:x'), onclick: () => editor.select(null) }),
            ),
            h('div', { class: 'te-inspector-body' },
                controls.length > 0 && !isDefault(editor.language) && h('p', { class: 'te-language-note' }, t('language_note').replace('{language}', editor.localeName(editor.language.locale))),
                ...(controls.length > 0 ? controls : [h('p', { class: 'te-empty' }, t(this.#emptyMessage(node)))]),
                !isCore(node) && h('button', { type: 'button', class: 'te-remove', html: icon('tabler:trash'), onclick: () => editor.remove(node.key) }, h('span', {}, t('block' === node.kind ? 'remove_block' : 'remove_section'))),
            ),
        );
        if (this.renaming) {
            title.focus();
            title.select();
        }
    }

    #emptyMessage(node) {
        if (node.fields.length > 0) {
            return 'language_no_fields';
        }

        return isCore(node) ? 'core_no_settings' : 'no_settings';
    }

    #controls({ node, group }) {
        const { editor } = this;
        const { language } = editor;
        const inOther = !isDefault(language);
        // Only blocks of the page template can show data of the page: header and footer are shared.
        const bindings = !inOther && 'block' === node.kind && 'template' === group.code && editor.state.sources.length > 0 ? node.bindings : null;

        return editableFields(node, language).map((field) => fieldControl(editor, field, valuesOf(node, field, language), defaultsOf(node, field, language), () => editor.commit([group.hook], {
            tag: `${node.key}:${language.locale}:${field.name}`,
            sidebar: ['text', 'title', 'label'].includes(field.name),
            inspector: false,
        }), bindings, inOther ? this.#inherited(node, field) : null));
    }

    /** What an empty field says in another language: where the value it shows comes from. */
    #inherited(node, field) {
        const { editor } = this;
        const { t } = editor;
        const { defaultLocale } = editor.language;
        const isOfDefault = field.name in node.values && !(field.name in (node.translations[defaultLocale] ?? {}));

        return isOfDefault ? t('empty_same_as_language').replace('{language}', editor.localeName(defaultLocale)) : t('empty_uses_original');
    }

    #nameInput(node) {
        const { editor } = this;
        const input = h('input', { class: 'form-control form-control-sm te-inspector-title', type: 'text', maxlength: 64, placeholder: node.label, 'aria-label': editor.t('rename') });
        const finish = (name) => {
            if (!this.renaming) {
                return;
            }
            this.renaming = false;
            null === name ? this.render() : editor.rename(node.key, name);
        };
        input.value = node.name ?? '';
        input.addEventListener('keydown', (event) => {
            if ('Enter' === event.key) {
                finish(input.value);
            } else if ('Escape' === event.key) {
                event.stopPropagation();
                finish(null);
            }
        });
        input.addEventListener('blur', () => finish(input.value));

        return input;
    }

    #menu({ key, visible, kind }) {
        const { editor } = this;
        const { t } = editor;
        const own = 'core' !== kind;
        const item = (label, iconName, action, attributes) => menuItem(editor, t(label), iconName, () => {
            editor.popover.close();
            action();
        }, attributes);

        return [
            own && item('duplicate', 'tabler:copy', () => editor.duplicate(key)),
            item('rename', 'tabler:pencil', () => {
                this.renaming = true;
                this.render();
            }),
            own && item('copy', 'tabler:clipboard', () => editor.copy(key)),
            item('paste', 'tabler:clipboard-plus', () => editor.paste(key), { disabled: !editor.canPaste(key) }),
            item(visible ? 'hide' : 'show', visible ? 'tabler:eye-off' : 'tabler:eye', () => editor.toggleVisible(key)),
            own && item('remove', 'tabler:trash', () => editor.remove(key), { class: 'te-picker-item is-danger' }),
        ];
    }
}
