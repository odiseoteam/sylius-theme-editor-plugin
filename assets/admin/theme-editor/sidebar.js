import { h, storage } from './dom.js';
import { fieldControl } from './fields/index.js';
import { LINK_ICONS } from './fields/link.js';
import { plainText } from './html.js';
import { emptyMessage, menuItem, picker, searchBox } from './picker.js';
import { childTypes, displayName, find, isCore, nestedTypes, rootTypes } from './tree.js';

const TEXT_FIELDS = ['text', 'title', 'label'];
const DROP_CLASSES = ['is-drop-before', 'is-drop-after', 'is-drop-inside'];

const typeItems = (entries) => entries
    .map(([code, type]) => ({ code, label: type.label, icon: type.icon, category: type.category ?? null }))
    .sort((a, b) => (a.category ?? '').localeCompare(b.category ?? ''));

/** The left column: the tree of sections and blocks, or the theme settings. */
export class Sidebar {
    #drag = null;

    constructor(editor) {
        this.editor = editor;
        this.element = editor.els.sidebar;

        this.element.addEventListener('click', (event) => this.#click(event));
        this.element.addEventListener('mouseover', (event) => editor.preview.post({ type: 'te:hover', key: event.target.closest('.te-row')?.dataset.key ?? null }));
        this.element.addEventListener('mouseleave', () => editor.preview.post({ type: 'te:hover', key: null }));
        this.element.addEventListener('dragstart', (event) => this.#dragStart(event));
        this.element.addEventListener('dragover', (event) => this.#dragOver(event));
        this.element.addEventListener('drop', (event) => this.#drop(event));
        this.element.addEventListener('dragend', () => this.#dragEnd());
    }

    render() {
        const { state, ui } = this.editor;
        const panel = 'theme' === ui.tab ? () => this.#themePanel() : () => this.#treePanel();
        this.element.replaceChildren(...[this.#channelSelector(), ...(state ? panel() : [])].filter(Boolean));
    }

    /** Each channel has its own design. Nothing to choose when the shop has one. */
    #channelSelector() {
        const { editor } = this;
        const { channel, channels } = editor.config;
        if (channels.length < 2) {
            return null;
        }
        const select = h('select', { class: 'form-select form-select-sm' }, ...channels.map(({ code, name }) => h('option', { value: code, selected: code === channel }, name)));
        select.addEventListener('change', async () => {
            if (!await editor.leaveTo(channels.find(({ code }) => code === select.value).url)) {
                select.value = channel;
            }
        });

        return h('label', { class: 'te-channel' }, h('span', {}, editor.t('channel')), select);
    }

    showSelected() {
        this.element.querySelector('.te-row.is-selected')?.scrollIntoView({ block: 'nearest' });
    }

    /** The key of the row above or below the selected one, as the tree shows them. */
    siblingOf(key, delta) {
        const keys = [...this.element.querySelectorAll('.te-row')].map((row) => row.dataset.key);

        return key || delta > 0 ? keys[keys.indexOf(key) + delta] ?? null : null;
    }

    // --- tree --------------------------------------------------------------------------------

    #treePanel() {
        const { state, t, icon } = this.editor;
        const resource = state.previewResource;

        return [
            h('h2', { class: 'te-panel-title' }, this.editor.page.label),
            resource && h('button', { type: 'button', class: 'te-resource', 'data-action': 'pick-resource', 'data-te-opener': '', title: t('change') },
                h('span', { class: 'te-row-icon', html: icon(LINK_ICONS[resource.type]) }),
                h('span', { class: 'te-resource-text' }, h('small', {}, t('preview_with')), h('strong', {}, resource.label)),
                h('span', { class: 'te-row-icon', html: icon('tabler:pencil') }),
            ),
            ...state.groups.map((group) => h('section', { class: 'te-group' },
                h('h3', { class: 'te-group-title' }, group.label),
                h('ul', { class: 'te-tree' }, ...group.nodes.flatMap((node) => this.#rows(node, 0))),
                this.#addButton('add_section', { 'data-action': 'add-section', 'data-group': group.code }),
            )),
        ];
    }

    #addButton(label, attributes) {
        return h('button', { type: 'button', class: 'te-add', 'data-te-opener': '', html: this.editor.icon('tabler:circle-plus'), ...attributes }, h('span', {}, this.editor.t(label)));
    }

    #rows(node, depth) {
        const { state, ui, t, icon } = this.editor;
        const accepts = childTypes(state, node).length > 0;
        const expandable = node.children.length > 0 || accepts;
        const expanded = expandable && ui.expanded.has(node.key);
        const detail = this.#subtitle(node);
        const action = (name, label, iconName) => h('button', { type: 'button', 'data-action': name, title: t(label), 'aria-label': t(label), html: icon(iconName) });

        const row = h('li', {
            class: `te-row${node.key === ui.selected ? ' is-selected' : ''}${node.visible ? '' : ' is-hidden'}`,
            'data-key': node.key,
            draggable: 'true',
            style: `--depth:${depth}`,
        },
            h('button', { type: 'button', class: 'te-row-toggle', 'data-action': 'expand', disabled: !expandable, 'aria-label': t(expanded ? 'collapse' : 'expand'), html: icon(expanded ? 'tabler:chevron-down' : 'tabler:chevron-right') }),
            h('span', { class: 'te-row-icon', html: this.editor.nodeIcon(node) }),
            h('span', { class: 'te-row-label' }, displayName(node), detail && h('em', {}, ` – ${detail}`)),
            h('span', { class: 'te-row-actions' },
                !isCore(node) && action('remove', 'remove', 'tabler:trash'),
                action('toggle', node.visible ? 'hide' : 'show', node.visible ? 'tabler:eye' : 'tabler:eye-off'),
            ),
        );
        if (!expanded) {
            return [row];
        }

        return [
            row,
            ...node.children.flatMap((child) => this.#rows(child, depth + 1)),
            accepts && h('li', {}, this.#addButton('add_block', { 'data-action': 'add-child', 'data-parent': node.key, style: `--depth:${depth}` })),
        ];
    }

    /** What a section or block says, to tell it from its siblings. */
    #subtitle(node) {
        if (isCore(node) || node.name) {
            return null;
        }
        const field = TEXT_FIELDS.find((name) => undefined !== node.values[name] || node.bindings?.[name]);
        if (field && node.bindings?.[field]) {
            return this.editor.state.sources.flatMap((source) => source.fields).find((item) => item.name === node.bindings[field])?.label ?? null;
        }
        const value = node.values[field];

        return 'string' === typeof value ? plainText(value) || null : null;
    }

    // --- theme settings ----------------------------------------------------------------------

    #themePanel() {
        const { editor } = this;
        const { theme } = editor.state;

        return [
            h('h2', { class: 'te-panel-title' }, editor.t('theme_settings')),
            ...theme.groups.map((group) => {
                const open = editor.ui.openTheme.has(group.code);
                const change = (field) => () => editor.commit([], { tag: `theme:${field.name}`, sidebar: false, inspector: false });

                return h('section', { class: 'te-accordion' },
                    h('button', { type: 'button', class: 'te-accordion-head', 'data-action': 'theme-group', 'data-group': group.code, 'aria-expanded': String(open) },
                        h('span', {}, group.label),
                        h('span', { class: 'te-row-icon', html: editor.icon(open ? 'tabler:chevron-down' : 'tabler:chevron-right') }),
                    ),
                    open && h('div', { class: 'te-accordion-body' }, ...group.fields.map((field) => fieldControl(editor, field, theme.values, {}, change(field)))),
                );
            }),
        ];
    }

    // --- clicks ------------------------------------------------------------------------------

    #click(event) {
        const { editor } = this;
        const button = event.target.closest('[data-action]');
        const key = event.target.closest('.te-row')?.dataset.key;
        const toggle = (set, value) => {
            set.has(value) ? set.delete(value) : set.add(value);
            this.render();
        };

        switch (button?.dataset.action) {
            case 'add-section':
                return this.#openSectionPicker(button);
            case 'add-child':
                return this.#openChildPicker(button);
            case 'pick-resource':
                return editor.popover.isOpen ? editor.popover.close() : this.#openResourcePicker(button);
            case 'theme-group':
                return toggle(editor.ui.openTheme, button.dataset.group);
            case 'expand':
                return toggle(editor.ui.expanded, key);
            case 'toggle':
                return editor.toggleVisible(key);
            case 'remove':
                return editor.remove(key);
            default:
                return key && editor.select(key);
        }
    }

    #openSectionPicker(button) {
        const { editor } = this;
        const group = editor.state.groups.find((item) => item.code === button.dataset.group);

        editor.popover.open(button, picker(editor, typeItems(rootTypes(editor.state)), {
            placeholder: editor.t('search_sections'),
            previewUrl: editor.state.sectionPreviewUrl,
            onPick: (type) => editor.addSection(group, type),
        }), { placement: 'right' });
    }

    #openChildPicker(button) {
        const { editor } = this;
        const { state } = editor;
        const { node } = find(state, button.dataset.parent);
        const entries = isCore(node)
            ? nestedTypes(state).map(([code, type]) => [code, { ...type, category: null }])
            : childTypes(state, node).map((code) => [code, state.blockTypes[code]]);

        editor.popover.open(button, picker(editor, typeItems(entries), {
            placeholder: editor.t('search_blocks'),
            onPick: (type) => editor.addChild(node.key, type),
        }), { placement: 'right' });
    }

    /** The product, category or page the template is previewed with. */
    #openResourcePicker(button) {
        const { editor } = this;
        const { type } = editor.state.previewResource;
        const list = h('div', { class: 'te-picker-items' });
        const { input, box } = searchBox(editor, editor.t('search_resource'));
        const fill = async () => {
            const items = await editor.api.links(type, input.value.trim()).catch((error) => editor.report(error) ?? []);
            list.replaceChildren(...(items.length > 0
                ? items.map((item) => menuItem(editor, item.label, LINK_ICONS[type], () => editor.previewWith(item.value.slice(type.length + 1))))
                : [emptyMessage(editor)]));
        };
        input.addEventListener('input', fill);
        editor.popover.open(button, [h('div', { class: 'te-picker-list' }, box, list)], { placement: 'right' });
        fill();
    }

    // --- drag and drop -----------------------------------------------------------------------

    #clearDropMarks() {
        this.element.querySelectorAll(DROP_CLASSES.map((name) => `.${name}`).join()).forEach((row) => row.classList.remove(...DROP_CLASSES));
    }

    #dragStart(event) {
        const row = event.target.closest?.('.te-row');
        if (!row) {
            return;
        }
        this.#drag = { key: row.dataset.key, target: null, mode: null };
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', this.#drag.key);
        row.classList.add('is-dragging');
    }

    #dragOver(event) {
        const row = event.target.closest?.('.te-row');
        this.#clearDropMarks();
        if (!this.#drag || !row) {
            return;
        }
        this.#drag.target = null;
        const bounds = row.getBoundingClientRect();
        const mode = this.#dropMode(row.dataset.key, (event.clientY - bounds.top) / bounds.height);
        if (!mode) {
            return;
        }
        event.preventDefault();
        Object.assign(this.#drag, { target: row.dataset.key, mode });
        row.classList.add(`is-drop-${mode}`);
    }

    /** Sections move among their siblings; a block also goes into any container that accepts its type. */
    #dropMode(key, position) {
        const { state } = this.editor;
        const from = find(state, this.#drag.key);
        const to = find(state, key);
        if (!from || !to || from.node === to.node || to.parents.includes(from.node)) {
            return null;
        }
        const isBlock = 'block' === from.node.kind;
        const accepts = (node) => isBlock && !isCore(node) && childTypes(state, node).includes(from.node.type);
        const inside = accepts(to.node);
        const beside = from.list === to.list || (null !== to.parent && accepts(to.parent));
        if (inside && (!beside || (position > 0.3 && position < 0.7))) {
            return 'inside';
        }

        return beside ? (position > 0.5 ? 'after' : 'before') : null;
    }

    #drop(event) {
        event.preventDefault();
        if (!this.#drag?.target) {
            return;
        }
        const { editor } = this;
        const { key, target, mode } = this.#drag;
        const from = find(editor.state, key);
        const to = find(editor.state, target);
        const offset = 'after' === mode ? 1 : 0;
        if ('inside' === mode) {
            editor.transfer(key, target, to.node.children.length);
        } else if (from.list === to.list) {
            editor.move(key, to.index + offset - (from.index < to.index ? 1 : 0));
        } else {
            editor.transfer(key, to.parent.key, to.index + offset);
        }
    }

    #dragEnd() {
        this.#drag = null;
        this.#clearDropMarks();
        this.element.querySelectorAll('.is-dragging').forEach((row) => row.classList.remove('is-dragging'));
    }
}

export const rememberResource = ({ channel, page }, code) => storage(sessionStorage, `odiseo-theme-editor:resource:${channel}:${page}`, code);
