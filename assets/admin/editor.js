// Theme editor screen: section tree on the left, the shop preview in an iframe, settings on the right.
const root = document.querySelector('[data-theme-editor]');
const config = JSON.parse(root.dataset.themeEditor);
const origin = window.location.origin;
// Texts come translated from the server; an unknown key shows as written.
const t = (key) => config.translations[key] ?? key;
const $ = (selector) => root.querySelector(selector);

const els = {
    sidebar: $('[data-te-sidebar]'),
    inspector: $('[data-te-inspector]'),
    layer: $('[data-te-layer]'),
    frame: $('[data-te-frame]'),
    frameWrap: $('[data-te-frame-wrap]'),
    status: $('[data-te-status]'),
    badge: $('[data-te-badge]'),
    save: $('[data-te-save]'),
    undo: $('[data-te-undo]'),
    redo: $('[data-te-redo]'),
    more: $('[data-te-more]'),
    inspect: $('[data-te-inspect]'),
    pageBtn: $('[data-te-page-btn]'),
};

const SAVE_DELAY = 300;
// The desktop preview never renders narrower than this: it is scaled down to fit instead.
const DESKTOP_MIN_WIDTH = 1200;
const HISTORY_LIMIT = 100;
const HISTORY_MERGE_MS = 1000;
const SHORTCUTS = [
    ['undo', 'Ctrl Z'], ['shortcut_hide_show', 'Ctrl Shift H'],
    ['redo', 'Ctrl Y'], ['remove', 'Shift ⌫'],
    ['save', 'Ctrl S'], ['shortcut_select_previous', 'Shift ↑'],
    ['shortcut_close', 'Esc'], ['shortcut_select_next', 'Shift ↓'],
];

let state = null;
const ui = { tab: 'sections', selected: null, expanded: new Set(), openTheme: new Set(), inspecting: true, device: 'desktop' };
const history = { stack: [], index: -1, tag: null, at: 0 };
const dirtyHooks = new Set();
let dirty = false;
let saveTimer = null;
let pending = Promise.resolve();
let popover = null;
let drag = null;
let fieldSequence = 0;
let scrollAfterRefresh = null;
let previewScale = 1;

// --- helpers ---------------------------------------------------------------------------------

const icon = (name) => root.querySelector(`template[data-te-icon="${name}"]`)?.innerHTML ?? '';
const post = (message) => els.frame.contentWindow?.postMessage(message, origin);
const uid = (prefix) => `${prefix}_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const setStatus = (text) => { els.status.textContent = text; };

function h(tag, attributes = {}, ...children) {
    const element = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) {
        if (null === value || undefined === value || false === value) {
            continue;
        }
        if ('html' === name) {
            element.innerHTML = value;
        } else if (name.startsWith('on')) {
            element.addEventListener(name.slice(2), value);
        } else {
            element.setAttribute(name, true === value ? '' : value);
        }
    }
    element.append(...children.filter((child) => null !== child && undefined !== child && false !== child));

    return element;
}

async function request(url, method, body) {
    const response = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': config.csrf },
        body: undefined === body ? undefined : JSON.stringify(body),
    });
    if (!response.ok) {
        throw new Error(`${method} ${url} answered ${response.status}`);
    }

    return response.json();
}

// --- tree ------------------------------------------------------------------------------------

function* walkList(list, parents, group) {
    for (const node of list) {
        yield { node, list, parent: parents.at(-1) ?? null, parents, group };
        if (node.children) {
            yield* walkList(node.children, [...parents, node], group);
        }
    }
}

function* walk() {
    for (const group of state.groups) {
        yield* walkList(group.nodes, [], group);
    }
}

function find(key) {
    for (const entry of walk()) {
        if (entry.node.key === key) {
            return { ...entry, index: entry.list.indexOf(entry.node) };
        }
    }

    return null;
}

const isCore = (node) => 'core' === node.kind;
const rootTypes = () => Object.entries(state.sectionTypes).filter(([, type]) => type.root);
const nestedTypes = () => Object.entries(state.sectionTypes).filter(([, type]) => type.nested);

function acceptsChildren(node) {
    if ('custom' === node.kind) {
        return state.sectionTypes[node.type].blocks.length > 0;
    }

    return isCore(node) && node.accepts && nestedTypes().length > 0;
}

function subtitle(node) {
    const value = isCore(node) ? null : (node.values.text ?? node.values.title ?? node.values.label);

    return 'string' === typeof value && '' !== value ? value : null;
}

function createBlock(parentKey, type, values = {}) {
    const definition = state.blockTypes[type];
    const id = uid(type);

    return { key: `${parentKey}|${id}`, id, kind: 'block', type, label: definition.label, icon: definition.icon, visible: true, fields: definition.fields, values: { ...definition.defaults, ...values }, defaults: {} };
}

function createSection(hook, type) {
    const definition = state.sectionTypes[type];
    const id = uid(type);
    const key = `${hook}|${id}`;

    return {
        key, hook, id, kind: 'custom', type, label: definition.label, icon: definition.icon, visible: true,
        fields: definition.fields, values: { ...definition.defaults }, defaults: {}, childHook: null, accepts: false,
        children: definition.presetBlocks.map((block) => createBlock(key, block.type, block.values)),
    };
}

function cloneNode(node, parentKey) {
    const copy = structuredClone(node);
    copy.id = uid(node.type);
    copy.key = 'block' === node.kind ? `${parentKey}|${copy.id}` : `${node.hook}|${copy.id}`;
    if (copy.children) {
        copy.children = copy.children.map((child) => cloneNode(child, copy.key));
    }

    return copy;
}

// --- history and saving ----------------------------------------------------------------------

const snapshot = () => JSON.stringify({ groups: state.groups, theme: state.theme.values });

function pushHistory(tag = null) {
    const now = Date.now();
    if (null !== tag && tag === history.tag && now - history.at < HISTORY_MERGE_MS) {
        history.stack[history.index] = snapshot();
    } else {
        history.stack.length = history.index + 1;
        history.stack.push(snapshot());
        if (history.stack.length > HISTORY_LIMIT) {
            history.stack.shift();
        }
        history.index = history.stack.length - 1;
    }
    history.tag = tag;
    history.at = now;
}

function restore(index) {
    if (index < 0 || index >= history.stack.length) {
        return;
    }
    const data = JSON.parse(history.stack[index]);
    state.groups = data.groups;
    state.theme.values = data.theme;
    history.index = index;
    history.tag = null;
    if (ui.selected && !find(ui.selected)) {
        ui.selected = null;
    }
    state.groups.forEach((group) => dirtyHooks.add(group.hook));
    render();
    scheduleSave();
}

// Every change goes through here: history, UI and the debounced draft save.
function commit(group, { tag = null, sidebar = true, inspector = true } = {}) {
    if (group) {
        dirtyHooks.add(group.hook);
    }
    pushHistory(tag);
    render({ sidebar, inspector });
    scheduleSave();
}

function payload() {
    const serialize = (node) => ({
        id: node.id,
        type: node.type,
        visible: node.visible,
        values: node.values,
        blocks: 'custom' === node.kind ? node.children.map(({ id, type, visible, values }) => ({ id, type, visible, values })) : undefined,
    });

    const hooks = {};
    const collect = (hook, nodes) => {
        hooks[hook] = nodes.map(serialize);
        nodes.filter((node) => node.childHook).forEach((node) => collect(node.childHook, node.children));
    };
    state.groups.forEach((group) => collect(group.hook, group.nodes));

    return { hooks, theme: state.theme.values };
}

function scheduleSave() {
    dirty = true;
    setStatus(t('saving'));
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => { pending = pending.then(save, save); }, SAVE_DELAY);
}

async function flush() {
    clearTimeout(saveTimer);
    if (dirty) {
        pending = pending.then(save, save);
    }
    await pending;
}

async function save() {
    if (!dirty) {
        return;
    }
    dirty = false;
    const hooks = [...dirtyHooks];
    dirtyHooks.clear();
    try {
        await request(config.draft, 'PUT', payload());
        state.hasDraft = true;
        renderChrome();
        post({ type: 'te:refresh', hooks });
    } catch (error) {
        console.error(error);
        hooks.forEach((hook) => dirtyHooks.add(hook));
        setStatus(t('save_failed'));
    }
}

async function publish() {
    await flush();
    setStatus(t('publishing'));
    try {
        await request(config.publish, 'POST');
        state.hasDraft = false;
        renderChrome();
        setStatus(t('saved_published'));
    } catch (error) {
        console.error(error);
        setStatus(t('publish_failed'));
    }
}

async function discard() {
    clearTimeout(saveTimer);
    dirty = false;
    await pending;
    await request(config.discard, 'POST');
    await load();
}

async function load() {
    setStatus(t('loading'));
    const response = await fetch(config.state, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        setStatus(t('load_failed'));

        return;
    }
    state = await response.json();
    if (ui.selected && !find(ui.selected)) {
        ui.selected = null;
    }
    history.stack = [];
    history.index = -1;
    pushHistory();
    dirtyHooks.clear();
    render();
    setStatus('');
    els.frame.src = state.previewUrl;
}

// --- actions ---------------------------------------------------------------------------------

function select(key, { fromPreview = false } = {}) {
    const entry = key ? find(key) : null;
    ui.selected = entry ? key : null;
    if (entry) {
        ui.tab = 'sections';
        entry.parents.forEach((parent) => ui.expanded.add(parent.key));
    }
    render();
    if (fromPreview) {
        els.sidebar.querySelector('.te-row.is-selected')?.scrollIntoView({ block: 'nearest' });
    } else {
        post({ type: 'te:select', key: ui.selected, scroll: true });
    }
}

function toggleVisible(key) {
    const entry = find(key);
    if (entry) {
        entry.node.visible = !entry.node.visible;
        commit(entry.group);
    }
}

function removeNode(key) {
    const entry = find(key);
    if (!entry || isCore(entry.node)) {
        return;
    }
    entry.list.splice(entry.index, 1);
    if (ui.selected === key || (ui.selected && !find(ui.selected))) {
        ui.selected = null;
    }
    commit(entry.group);
}

function duplicateNode(key) {
    const entry = find(key);
    if (!entry || isCore(entry.node)) {
        return;
    }
    const copy = cloneNode(entry.node, entry.parent?.key);
    entry.list.splice(entry.index + 1, 0, copy);
    ui.selected = scrollAfterRefresh = copy.key;
    commit(entry.group);
}

function moveNode(key, toIndex) {
    const entry = find(key);
    if (!entry || toIndex < 0 || toIndex >= entry.list.length || toIndex === entry.index) {
        return;
    }
    entry.list.splice(toIndex, 0, ...entry.list.splice(entry.index, 1));
    commit(entry.group);
}

function addSection(group, type) {
    const node = createSection(group.hook, type);
    group.nodes.push(node);
    ui.selected = scrollAfterRefresh = node.key;
    commit(group);
}

function addChild(parentKey, type) {
    const entry = find(parentKey);
    if (!entry) {
        return;
    }
    const child = isCore(entry.node) ? createSection(entry.node.childHook, type) : createBlock(entry.node.key, type);
    entry.node.children.push(child);
    ui.expanded.add(parentKey);
    ui.selected = scrollAfterRefresh = child.key;
    commit(entry.group);
}

function selectSibling(delta) {
    const keys = [...els.sidebar.querySelectorAll('.te-row')].map((row) => row.dataset.key);
    const next = keys[keys.indexOf(ui.selected) + delta];
    if (next && (ui.selected || delta > 0)) {
        select(next);
    }
}

// --- rendering -------------------------------------------------------------------------------

function render({ sidebar = true, inspector = true } = {}) {
    renderChrome();
    if (sidebar) {
        renderSidebar();
    }
    if (inspector) {
        renderInspector();
    }
    syncPreview();
}

function renderChrome() {
    root.querySelectorAll('[data-te-tab]').forEach((tab) => tab.classList.toggle('is-active', tab.dataset.teTab === ui.tab));
    root.querySelectorAll('[data-te-device]').forEach((button) => button.classList.toggle('is-active', button.dataset.teDevice === ui.device));
    els.inspect.classList.toggle('is-active', ui.inspecting);
    els.frameWrap.classList.toggle('is-mobile', 'mobile' === ui.device);
    els.undo.disabled = history.index <= 0;
    els.redo.disabled = history.index >= history.stack.length - 1;
    els.save.disabled = !state.hasDraft;
    els.badge.textContent = state.hasDraft ? t('unpublished') : t('published');
    els.badge.className = `badge ${state.hasDraft ? 'bg-yellow-lt' : 'bg-green-lt'}`;

    const page = config.pages.find((item) => item.code === config.page);
    $('[data-te-page-label]').textContent = page.label;
    $('[data-te-page-icon]').innerHTML = icon(page.icon);
}

function renderSidebar() {
    els.sidebar.replaceChildren(...('theme' === ui.tab ? themePanel() : treePanel()));
}

function treePanel() {
    const page = config.pages.find((item) => item.code === config.page);

    return [
        h('h2', { class: 'te-panel-title' }, page.label),
        ...state.groups.map((group) => h('section', { class: 'te-group' },
            h('h3', { class: 'te-group-title' }, group.label),
            h('ul', { class: 'te-tree' }, ...group.nodes.flatMap((node) => treeRows(node, 0))),
            h('button', { type: 'button', class: 'te-add', 'data-action': 'add-section', 'data-group': group.code, html: icon('tabler:circle-plus') }, h('span', {}, t('add_section'))),
        )),
    ];
}

function treeRows(node, depth) {
    const expandable = 'block' !== node.kind && (node.children.length > 0 || acceptsChildren(node));
    const expanded = expandable && ui.expanded.has(node.key);
    const detail = subtitle(node);

    const row = h('li', {
        class: `te-row${node.key === ui.selected ? ' is-selected' : ''}${node.visible ? '' : ' is-hidden'}`,
        'data-key': node.key,
        draggable: 'true',
        style: `--depth:${depth}`,
    },
        h('button', { type: 'button', class: 'te-row-toggle', 'data-action': 'expand', disabled: !expandable, 'aria-label': expanded ? t('collapse') : t('expand'), html: icon(expanded ? 'tabler:chevron-down' : 'tabler:chevron-right') }),
        h('span', { class: 'te-row-icon', html: icon(node.icon ?? ('block' === node.kind ? 'tabler:square' : 'tabler:section')) }),
        h('span', { class: 'te-row-label' }, node.label, detail && h('em', {}, ` – ${detail}`)),
        h('span', { class: 'te-row-actions' },
            !isCore(node) && h('button', { type: 'button', 'data-action': 'remove', title: t('remove'), 'aria-label': t('remove'), html: icon('tabler:trash') }),
            h('button', { type: 'button', 'data-action': 'toggle', title: node.visible ? t('hide') : t('show'), 'aria-label': node.visible ? t('hide') : t('show'), html: icon(node.visible ? 'tabler:eye' : 'tabler:eye-off') }),
        ),
    );
    if (!expanded) {
        return [row];
    }

    return [
        row,
        ...node.children.flatMap((child) => treeRows(child, depth + 1)),
        acceptsChildren(node) && h('li', {}, h('button', { type: 'button', class: 'te-add', 'data-action': 'add-child', 'data-parent': node.key, style: `--depth:${depth}`, html: icon('tabler:circle-plus') }, h('span', {}, t('add_block')))),
    ];
}

function themePanel() {
    return [
        h('h2', { class: 'te-panel-title' }, t('theme_settings')),
        ...state.theme.groups.map((group) => {
            const open = ui.openTheme.has(group.code);

            return h('section', { class: 'te-accordion' },
                h('button', { type: 'button', class: 'te-accordion-head', 'data-action': 'theme-group', 'data-group': group.code, 'aria-expanded': String(open), html: `<span></span>${icon(open ? 'tabler:chevron-down' : 'tabler:chevron-right')}` }),
                open && h('div', { class: 'te-accordion-body' }, ...group.fields.map((field) => fieldControl(field, state.theme.values, {}, () => commit(null, { tag: `theme:${field.name}`, sidebar: false, inspector: false })))),
            );
        }).map((section, index) => {
            section.querySelector('.te-accordion-head span').textContent = state.theme.groups[index].label;

            return section;
        }),
    ];
}

function renderInspector() {
    const entry = 'sections' === ui.tab && ui.selected ? find(ui.selected) : null;
    root.classList.toggle('has-inspector', null !== entry);
    els.inspector.hidden = null === entry;
    if (!entry) {
        els.inspector.replaceChildren();

        return;
    }

    const { node, group } = entry;
    const controls = node.fields.map((field) => fieldControl(field, node.values, node.defaults, () => commit(group, {
        tag: `${node.key}:${field.name}`,
        sidebar: ['text', 'title', 'label'].includes(field.name),
        inspector: false,
    })));

    els.inspector.replaceChildren(
        h('div', { class: 'te-inspector-head' },
            h('span', { class: 'te-row-icon', html: icon(node.icon ?? 'tabler:section') }),
            h('span', { class: 'te-inspector-title' }, node.label),
            h('button', { type: 'button', class: 'te-icon-btn', title: t('close'), 'aria-label': t('close'), html: icon('tabler:x'), onclick: () => select(null) }),
        ),
        h('div', { class: 'te-inspector-body' },
            ...(controls.length > 0 ? controls : [h('p', { class: 'te-empty' }, isCore(node) ? t('core_no_settings') : t('no_settings'))]),
            !isCore(node) && h('button', { type: 'button', class: 'te-remove', html: icon('tabler:trash'), onclick: () => removeNode(node.key) }, h('span', {}, t('block' === node.kind ? 'remove_block' : 'remove_section'))),
        ),
    );
}

// One control per field type. It writes straight into `values` and calls onChange.
function fieldControl(field, values, defaults, onChange) {
    if ('header' === field.type) {
        return h('h4', { class: 'te-field-header' }, field.label);
    }

    const id = `te-field-${++fieldSequence}`;
    const fallback = defaults[field.name];
    const hasFallback = undefined !== fallback && null !== fallback;
    const current = () => values[field.name] ?? fallback ?? field.default;
    const set = (value) => {
        if (undefined === value || '' === value || null === value) {
            delete values[field.name];
        } else {
            values[field.name] = value;
        }
        onChange();
    };
    const label = h('label', { for: id }, field.label);
    const wrap = (inline, control) => h('div', { class: `te-field${inline ? ' te-field--inline' : ''}` }, label, control);

    switch (field.type) {
        case 'textarea':
        case 'text':
        case 'url': {
            const input = h('textarea' === field.type ? 'textarea' : 'input', {
                id, class: 'form-control', rows: 'textarea' === field.type ? 4 : null, type: 'textarea' === field.type ? null : 'text',
                placeholder: hasFallback ? String(fallback) : ('url' === field.type ? t('url_placeholder') : null),
                oninput: () => set(input.value),
            });
            input.value = values[field.name] ?? '';

            return h('div', { class: 'te-field' }, label, input, hasFallback && h('div', { class: 'te-hint' }, t('empty_uses_original')));
        }
        case 'number': {
            const input = h('input', { id, class: 'form-control', type: 'number', min: field.min, max: field.max, placeholder: hasFallback ? String(fallback) : null, oninput: () => set('' === input.value ? undefined : Number(input.value)) });
            input.value = values[field.name] ?? '';

            return wrap(true, input);
        }
        case 'range': {
            const slider = h('input', { type: 'range', min: field.min, max: field.max, step: field.step ?? 1, 'aria-label': field.label });
            const number = h('input', { id, class: 'form-control', type: 'number', min: field.min, max: field.max, step: field.step ?? 1, placeholder: hasFallback ? String(fallback) : '–' });
            slider.value = current() ?? field.min;
            number.value = values[field.name] ?? '';
            slider.addEventListener('input', () => { number.value = slider.value; set(Number(slider.value)); });
            number.addEventListener('input', () => {
                if ('' !== number.value) {
                    slider.value = number.value;
                }
                set('' === number.value ? undefined : Number(number.value));
            });

            return wrap(true, h('div', { class: 'te-range' }, slider, h('div', { class: 'input-group input-group-sm' }, number, field.unit && h('span', { class: 'input-group-text' }, field.unit))));
        }
        case 'select': {
            const selectEl = h('select', { id, class: 'form-select', onchange: () => set(selectEl.value) },
                ...Object.entries(field.options).map(([value, text]) => h('option', { value }, text)));
            selectEl.value = current() ?? Object.keys(field.options)[0];

            return wrap(true, selectEl);
        }
        case 'segmented': {
            const group = h('div', { class: 'te-segmented', role: 'radiogroup', 'aria-label': field.label },
                ...Object.entries(field.options).map(([value, text]) => h('button', { type: 'button', role: 'radio', 'data-value': value, title: text }, text)));
            const paint = () => group.querySelectorAll('button').forEach((button) => {
                const active = button.dataset.value === (current() ?? Object.keys(field.options)[0]);
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-checked', String(active));
            });
            group.addEventListener('click', (event) => {
                const button = event.target.closest('button');
                if (button) {
                    set(button.dataset.value);
                    paint();
                }
            });
            paint();
            label.removeAttribute('for');

            return wrap(true, group);
        }
        case 'toggle': {
            const input = h('input', { id, class: 'form-check-input', type: 'checkbox', role: 'switch', onchange: () => set(input.checked) });
            input.checked = true === current();

            return wrap(true, h('div', { class: 'form-check form-switch m-0 d-flex justify-content-end' }, input));
        }
        case 'color': {
            const swatch = h('input', { type: 'color', 'aria-label': field.label });
            const hex = h('input', { id, class: 'form-control', type: 'text', placeholder: t('color_placeholder'), maxlength: 7, spellcheck: 'false' });
            const clear = h('button', { type: 'button', class: 'te-icon-btn', title: t('clear_color'), 'aria-label': t('clear_color'), html: icon('tabler:x') });
            const box = h('div', { class: 'te-color' }, swatch, hex, clear);
            const paint = () => {
                const value = values[field.name];
                box.classList.toggle('is-empty', !value);
                swatch.value = value ?? '#ffffff';
                if (document.activeElement !== hex) {
                    hex.value = value ?? '';
                }
                clear.hidden = !value;
            };
            swatch.addEventListener('input', () => { set(swatch.value); paint(); });
            hex.addEventListener('input', () => {
                if (/^#[0-9a-f]{6}$/i.test(hex.value)) {
                    set(hex.value.toLowerCase());
                    paint();
                } else if ('' === hex.value) {
                    set(undefined);
                    paint();
                }
            });
            clear.addEventListener('click', () => { set(undefined); paint(); });
            paint();

            return wrap(true, box);
        }
        default:
            return h('div', {});
    }
}

// Fits the preview in the stage: full size when it is wide enough, scaled down otherwise.
function fitPreview() {
    const { clientWidth: width, clientHeight: height } = els.frameWrap;
    const scale = 'mobile' === ui.device ? 1 : Math.min(1, width / DESKTOP_MIN_WIDTH);
    els.frame.style.width = `${width / scale}px`;
    els.frame.style.height = `${height / scale}px`;
    els.frame.style.transform = 1 === scale ? '' : `scale(${scale})`;
    if (scale !== previewScale) {
        previewScale = scale;
        if (state) {
            syncPreview();
        }
    }
}

function syncPreview() {
    const nodes = {};
    for (const { node, list } of walk()) {
        const index = list.indexOf(node);
        nodes[node.key] = { label: node.label, canRemove: !isCore(node), canDuplicate: !isCore(node), canMoveUp: index > 0, canMoveDown: index < list.length - 1 };
    }
    post({ type: 'te:meta', nodes, accent: getComputedStyle(root).getPropertyValue('--tblr-primary').trim() || '#206bc4', scale: previewScale, titles: { up: t('move_up'), down: t('move_down'), duplicate: t('duplicate'), toggle: t('hide'), remove: t('remove') } });
}

// --- popovers --------------------------------------------------------------------------------

function closePopover() {
    popover?.remove();
    popover = null;
}

function openPopover(anchor, content, { placement = 'bottom', className = '' } = {}) {
    closePopover();
    popover = h('div', { class: `te-popover ${className}`, role: 'dialog' }, ...content);
    els.layer.append(popover);

    const rect = anchor.getBoundingClientRect();
    const clamp = (value, max) => Math.max(8, Math.min(value, max));
    const left = 'right' === placement ? rect.right + 12 : ('bottom-end' === placement ? rect.right - popover.offsetWidth : rect.left + rect.width / 2 - popover.offsetWidth / 2);
    const top = 'right' === placement ? rect.top - 48 : rect.bottom + 6;
    popover.style.left = `${clamp(left, window.innerWidth - popover.offsetWidth - 8)}px`;
    popover.style.top = `${clamp(top, window.innerHeight - popover.offsetHeight - 8)}px`;
    popover.querySelector('input')?.focus();
}

// Searchable list, grouped by category when items have one; optional live thumbnail on the right.
function pickerContent(items, { onPick, placeholder, previewUrl = null }) {
    const list = h('div', { class: 'te-picker-items' });
    const thumb = previewUrl ? h('iframe', { title: t('preview'), tabindex: '-1', loading: 'lazy' }) : null;
    const showPreview = (code) => {
        const url = previewUrl.replace('__type__', code);
        if (thumb.dataset.url !== url) {
            thumb.dataset.url = url;
            thumb.src = url;
        }
    };
    const paint = (query) => {
        const matches = items.filter((item) => item.label.toLowerCase().includes(query.trim().toLowerCase()));
        const children = [];
        let category = null;
        for (const item of matches) {
            if (item.category && item.category !== category) {
                category = item.category;
                children.push(h('div', { class: 'te-picker-category' }, category));
            }
            children.push(h('button', { type: 'button', class: 'te-picker-item', 'data-code': item.code, html: icon(item.icon) }, item.label));
        }
        list.replaceChildren(...(children.length > 0 ? children : [h('p', { class: 'te-empty p-2' }, t('no_results'))]));
        if (thumb && matches.length > 0) {
            showPreview(matches[0].code);
        }
    };
    const search = h('input', { class: 'form-control', type: 'search', placeholder, 'aria-label': placeholder, oninput: () => paint(search.value) });
    search.addEventListener('keydown', (event) => {
        if ('Enter' === event.key) {
            list.querySelector('.te-picker-item')?.click();
        }
    });
    list.addEventListener('click', (event) => {
        const item = event.target.closest('.te-picker-item');
        if (item) {
            closePopover();
            onPick(item.dataset.code);
        }
    });
    if (thumb) {
        const hover = (event) => {
            const item = event.target.closest?.('.te-picker-item');
            if (item) {
                showPreview(item.dataset.code);
            }
        };
        list.addEventListener('mouseover', hover);
        list.addEventListener('focusin', hover);
    }
    paint('');

    return [
        h('div', { class: 'te-picker-list' }, h('div', { class: 'te-picker-search', html: icon('tabler:search') }, search), list),
        thumb && h('div', { class: 'te-picker-preview' }, h('div', { class: 'te-picker-thumb' }, thumb)),
    ];
}

const typeItems = (entries) => entries
    .map(([code, type]) => ({ code, label: type.label, icon: type.icon, category: type.category ?? null }))
    .sort((a, b) => (a.category ?? '').localeCompare(b.category ?? ''));

function openSectionPicker(anchor, group) {
    openPopover(anchor, pickerContent(typeItems(rootTypes()), {
        placeholder: t('search_sections'),
        previewUrl: state.sectionPreviewUrl,
        onPick: (type) => addSection(group, type),
    }), { placement: 'right' });
}

function openChildPicker(anchor, parentKey) {
    const { node } = find(parentKey);
    const entries = isCore(node)
        ? nestedTypes()
        : state.sectionTypes[node.type].blocks.map((code) => [code, state.blockTypes[code]]);

    openPopover(anchor, pickerContent(typeItems(entries).map((item) => ({ ...item, category: null })), {
        placeholder: t('search_blocks'),
        onPick: (type) => addChild(parentKey, type),
    }), { placement: 'right' });
}

function openPagePicker() {
    openPopover(els.pageBtn, pickerContent(config.pages.map((page) => ({ code: page.code, label: page.label, icon: page.icon })), {
        placeholder: t('search_pages'),
        onPick: async (code) => {
            if (code !== config.page) {
                await flush();
                window.location.href = config.pages.find((page) => page.code === code).url;
            }
        },
    }));
}

function openMoreMenu() {
    const item = (label, iconName, onclick, attributes = {}) => h('button', { type: 'button', class: 'te-picker-item', html: icon(iconName), onclick, ...attributes }, label);
    const discardItem = item(t('discard'), 'tabler:rotate', () => {
        // Second click confirms: a native confirm() would block the page.
        if ('1' === discardItem.dataset.armed) {
            closePopover();
            discard();
        } else {
            discardItem.dataset.armed = '1';
            discardItem.lastChild.textContent = t('discard_confirm');
        }
    }, { class: 'te-picker-item is-danger', disabled: !state.hasDraft });

    openPopover(els.more, [
        item(t('view_store'), 'tabler:external-link', () => { closePopover(); window.open(state.storeUrl, '_blank', 'noopener'); }),
        item(t('shortcuts'), 'tabler:keyboard', () => { closePopover(); openShortcuts(); }),
        discardItem,
    ], { placement: 'bottom-end', className: 'te-menu' });
}

function openShortcuts() {
    const backdrop = h('div', { class: 'te-backdrop', onclick: (event) => event.target === backdrop && backdrop.remove() },
        h('div', { class: 'te-dialog', role: 'dialog', 'aria-label': t('shortcuts') },
            h('div', { class: 'te-dialog-head' }, t('shortcuts'), h('button', { type: 'button', class: 'te-icon-btn', 'aria-label': t('close'), html: icon('tabler:x'), onclick: () => backdrop.remove() })),
            h('div', { class: 'te-dialog-body' }, ...SHORTCUTS.map(([label, keys]) => h('div', { class: 'te-shortcut' }, t(label), h('span', {}, ...keys.split(' ').map((key) => h('kbd', { class: 'ms-1' }, key)))))),
        ),
    );
    els.layer.append(backdrop);
}

// --- events ----------------------------------------------------------------------------------

els.sidebar.addEventListener('click', (event) => {
    const action = event.target.closest('[data-action]')?.dataset.action;
    const row = event.target.closest('.te-row');

    if ('add-section' === action) {
        const button = event.target.closest('[data-action]');
        openSectionPicker(button, state.groups.find((group) => group.code === button.dataset.group));
    } else if ('add-child' === action) {
        const button = event.target.closest('[data-action]');
        openChildPicker(button, button.dataset.parent);
    } else if ('theme-group' === action) {
        const code = event.target.closest('[data-action]').dataset.group;
        ui.openTheme.has(code) ? ui.openTheme.delete(code) : ui.openTheme.add(code);
        renderSidebar();
    } else if (row && 'expand' === action) {
        ui.expanded.has(row.dataset.key) ? ui.expanded.delete(row.dataset.key) : ui.expanded.add(row.dataset.key);
        renderSidebar();
    } else if (row && 'toggle' === action) {
        toggleVisible(row.dataset.key);
    } else if (row && 'remove' === action) {
        removeNode(row.dataset.key);
    } else if (row) {
        select(row.dataset.key);
    }
});

els.sidebar.addEventListener('mouseover', (event) => post({ type: 'te:hover', key: event.target.closest('.te-row')?.dataset.key ?? null }));
els.sidebar.addEventListener('mouseleave', () => post({ type: 'te:hover', key: null }));

const clearDropMarks = () => els.sidebar.querySelectorAll('.is-drop-before, .is-drop-after').forEach((row) => row.classList.remove('is-drop-before', 'is-drop-after'));

els.sidebar.addEventListener('dragstart', (event) => {
    const row = event.target.closest?.('.te-row');
    if (!row) {
        return;
    }
    drag = { key: row.dataset.key, target: null, after: false };
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', drag.key);
    row.classList.add('is-dragging');
});
els.sidebar.addEventListener('dragover', (event) => {
    const row = event.target.closest?.('.te-row');
    clearDropMarks();
    if (!drag || !row) {
        return;
    }
    const from = find(drag.key);
    const to = find(row.dataset.key);
    // Sections and blocks only move among their siblings.
    if (!from || !to || from.list !== to.list || from.node === to.node) {
        drag.target = null;

        return;
    }
    event.preventDefault();
    const bounds = row.getBoundingClientRect();
    drag.target = to.node.key;
    drag.after = event.clientY > bounds.top + bounds.height / 2;
    row.classList.add(drag.after ? 'is-drop-after' : 'is-drop-before');
});
els.sidebar.addEventListener('drop', (event) => {
    event.preventDefault();
    if (drag?.target) {
        const from = find(drag.key);
        const to = find(drag.target);
        const index = to.index + (drag.after ? 1 : 0) - (from.index < to.index ? 1 : 0);
        moveNode(drag.key, index);
    }
});
els.sidebar.addEventListener('dragend', () => {
    drag = null;
    clearDropMarks();
    els.sidebar.querySelectorAll('.is-dragging').forEach((row) => row.classList.remove('is-dragging'));
});

root.querySelectorAll('[data-te-tab]').forEach((tab) => tab.addEventListener('click', () => {
    ui.tab = tab.dataset.teTab;
    render();
}));
root.querySelectorAll('[data-te-device]').forEach((button) => button.addEventListener('click', () => {
    ui.device = button.dataset.teDevice;
    renderChrome();
    // The page reflows at the new width: bring the selected section back into view.
    setTimeout(() => post({ type: 'te:select', key: ui.selected, scroll: true }), 250);
}));
els.inspect.addEventListener('click', () => {
    ui.inspecting = !ui.inspecting;
    renderChrome();
    post({ type: 'te:inspect', on: ui.inspecting });
});
els.undo.addEventListener('click', () => restore(history.index - 1));
els.redo.addEventListener('click', () => restore(history.index + 1));
els.save.addEventListener('click', publish);
els.more.addEventListener('click', (event) => { event.stopPropagation(); popover ? closePopover() : openMoreMenu(); });
els.pageBtn.addEventListener('click', (event) => { event.stopPropagation(); popover ? closePopover() : openPagePicker(); });

document.addEventListener('mousedown', (event) => {
    if (popover && !popover.contains(event.target) && !event.target.closest('[data-action^="add-"], [data-te-more], [data-te-page-btn]')) {
        closePopover();
    }
});
window.addEventListener('blur', closePopover);

function shortcut(key, { ctrl = false, shift = false, typing = false } = {}) {
    if (ctrl && 's' === key) {
        if (state.hasDraft || dirty) {
            publish();
        }
    } else if (ctrl && !typing && ('y' === key || ('z' === key && shift))) {
        restore(history.index + 1);
    } else if (ctrl && !typing && 'z' === key) {
        restore(history.index - 1);
    } else if (ctrl && shift && 'h' === key && ui.selected) {
        toggleVisible(ui.selected);
    } else if (shift && !typing && 'backspace' === key && ui.selected) {
        removeNode(ui.selected);
    } else if (shift && !typing && ('arrowup' === key || 'arrowdown' === key)) {
        selectSibling('arrowup' === key ? -1 : 1);
    } else if ('escape' === key) {
        const dialog = els.layer.querySelector('.te-backdrop');
        if (dialog) {
            dialog.remove();
        } else if (popover) {
            closePopover();
        } else if (ui.selected) {
            select(null);
        }
    } else {
        return false;
    }

    return true;
}

document.addEventListener('keydown', (event) => {
    const typing = event.target.matches?.('input, textarea, select');
    if (shortcut(event.key.toLowerCase(), { ctrl: event.ctrlKey || event.metaKey, shift: event.shiftKey, typing }) && 'escape' !== event.key.toLowerCase()) {
        event.preventDefault();
    }
});

window.addEventListener('message', (event) => {
    if (event.origin !== origin || event.source !== els.frame.contentWindow || !event.data || !state) {
        return;
    }
    const { type, key } = event.data;
    if ('te:ready' === type) {
        syncPreview();
        post({ type: 'te:inspect', on: ui.inspecting });
        post({ type: 'te:select', key: ui.selected, scroll: true });
    } else if ('te:refreshed' === type) {
        syncPreview();
        post({ type: 'te:select', key: ui.selected, scroll: null !== scrollAfterRefresh && scrollAfterRefresh === ui.selected });
        scrollAfterRefresh = null;
        if (!dirty) {
            setStatus('');
        }
    } else if ('te:select' === type) {
        closePopover();
        select(key, { fromPreview: true });
    } else if ('te:key' === type) {
        shortcut(key, { ctrl: 'escape' !== key, shift: event.data.shift });
    } else if ('te:action' === type) {
        const entry = find(key);
        if (!entry) {
            return;
        }
        if ('up' === event.data.action || 'down' === event.data.action) {
            moveNode(key, entry.index + ('up' === event.data.action ? -1 : 1));
        } else if ('duplicate' === event.data.action) {
            duplicateNode(key);
        } else if ('toggle' === event.data.action) {
            toggleVisible(key);
        } else if ('remove' === event.data.action) {
            removeNode(key);
        }
    }
});

new ResizeObserver(fitPreview).observe(els.frameWrap);

load();
