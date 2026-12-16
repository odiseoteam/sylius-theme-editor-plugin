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
    ['shortcut_duplicate', 'Ctrl D'], ['shortcut_select_next', 'Shift ↓'],
    ['shortcut_copy', 'Ctrl C'], ['shortcut_paste', 'Ctrl V'],
    ['shortcut_close', 'Esc'],
];
const CLIPBOARD_KEY = 'odiseo-theme-editor:clipboard';
const RESOURCE_KEY = `odiseo-theme-editor:resource:${config.page}`;
const LINK_TYPES = ['product', 'taxon', 'page'];
const LINK_ICONS = { home: 'tabler:home', product: 'tabler:tag', taxon: 'tabler:category', page: 'tabler:file-text' };
const URL_PATTERN = /^(https?:\/\/|\/|#|mailto:|tel:)/i;
const REFERENCE_PATTERN = /^(home|(product|taxon|page):[\w.-]+)$/;
// The same short list of tags the server keeps.
const RICH_TAGS = new Set(['P', 'BR', 'STRONG', 'EM', 'U', 'S', 'A', 'UL', 'OL', 'LI', 'H2', 'H3', 'H4', 'BLOCKQUOTE']);
const RICH_RENAMED = { B: 'STRONG', I: 'EM', DIV: 'P', H1: 'H2', H5: 'H4', H6: 'H4', STRIKE: 'S', DEL: 'S' };
const RICH_DROPPED = new Set(['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'TEMPLATE', 'NOSCRIPT', 'SVG', 'MATH', 'FORM']);

let state = null;
const ui = { tab: 'sections', selected: null, expanded: new Set(), openTheme: new Set(), inspecting: true, device: 'desktop', renaming: false, resource: null };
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
let uidSequence = 0;
const linkLabels = new Map();

// --- helpers ---------------------------------------------------------------------------------

const icon = (name) => root.querySelector(`template[data-te-icon="${name}"]`)?.innerHTML ?? '';
const post = (message) => els.frame.contentWindow?.postMessage(message, origin);
const uid = (prefix) => `${prefix}_${Date.now().toString(36)}${(++uidSequence).toString(36)}${Math.random().toString(36).slice(2, 5)}`;
const displayName = (node) => node.name || node.label;
const plainText = (html) => new DOMParser().parseFromString(String(html), 'text/html').body.textContent.replace(/\s+/g, ' ').trim();
const escapeHtml = (text) => text.replace(/[&<>"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[char]);

function storage(area, key, value) {
    try {
        if (undefined === value) {
            return area.getItem(key);
        }
        null === value ? area.removeItem(key) : area.setItem(key, value);
    } catch (error) {
        console.warn(error);
    }

    return null;
}

// Rich text as the server will store it: a few tags, links with a safe href, nothing else.
function cleanHtml(html) {
    const render = (parent) => [...parent.childNodes].map((child) => {
        if (Node.TEXT_NODE === child.nodeType) {
            return escapeHtml(child.nodeValue);
        }
        if (Node.ELEMENT_NODE !== child.nodeType || RICH_DROPPED.has(child.tagName)) {
            return '';
        }
        const tag = RICH_RENAMED[child.tagName] ?? child.tagName;
        if ('BR' === tag) {
            return '<br>';
        }
        const inner = render(child);
        if (!RICH_TAGS.has(tag)) {
            return inner;
        }
        if ('A' !== tag) {
            return `<${tag.toLowerCase()}>${inner}</${tag.toLowerCase()}>`;
        }
        const href = (child.getAttribute('href') ?? '').trim();

        return URL_PATTERN.test(href) ? `<a href="${escapeHtml(href)}"${'_blank' === child.getAttribute('target') ? ' target="_blank" rel="noopener noreferrer"' : ''}>${inner}</a>` : inner;
    }).join('');
    const body = new DOMParser().parseFromString(String(html), 'text/html').body;

    return '' === body.textContent.trim() ? '' : render(body);
}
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

// The block or section types a node can hold.
function childTypes(node) {
    if ('custom' === node.kind) {
        return state.sectionTypes[node.type]?.blocks ?? [];
    }
    if ('block' === node.kind) {
        return state.blockTypes[node.type]?.blocks ?? [];
    }

    return node.accepts ? nestedTypes().map(([code]) => code) : [];
}

const acceptsChildren = (node) => childTypes(node).length > 0;
// Blocks are keyed by the section that holds them, however deep they are.
const sectionKeyOf = (entry) => [...entry.parents, entry.node].find((node) => 'custom' === node.kind)?.key ?? null;

function subtitle(node) {
    if (isCore(node) || node.name) {
        return null;
    }
    const field = ['text', 'title', 'label'].find((name) => undefined !== node.values[name] || node.bindings?.[name]);
    if (field && node.bindings?.[field]) {
        return state.sources.flatMap((source) => source.fields).find((item) => item.name === node.bindings[field])?.label ?? null;
    }
    const value = node.values[field];
    const text = 'string' === typeof value ? plainText(value) : '';

    return '' !== text ? text : null;
}

function createBlock(sectionKey, type, values = null, presets = null) {
    const definition = state.blockTypes[type];
    const id = uid(type);

    return {
        key: `${sectionKey}|${id}`, id, kind: 'block', type, label: definition.label, name: null, icon: definition.icon, visible: true,
        fields: definition.fields, values: { ...definition.defaults, ...(values ?? {}) }, defaults: {}, bindings: {},
        children: (presets ?? definition.presetBlocks).map((preset) => createBlock(sectionKey, preset.type, preset.values, preset.blocks)),
    };
}

function createSection(hook, type, values = null, presets = null) {
    const definition = state.sectionTypes[type];
    const id = uid(type);
    const key = `${hook}|${id}`;

    return {
        key, hook, id, kind: 'custom', type, label: definition.label, name: null, icon: definition.icon, visible: true,
        fields: definition.fields, values: values ?? { ...definition.defaults }, defaults: {}, childHook: null, accepts: false,
        children: (presets ?? definition.presetBlocks).map((preset) => createBlock(key, preset.type, preset.values, preset.blocks)),
    };
}

// Rebuilds a copied node from the current definitions, with new ids. Null when its type cannot go there.
function recreate(source, allowed, sectionKey, hook = null) {
    if (!allowed.includes(source.type)) {
        return null;
    }
    const node = 'block' === source.kind
        ? createBlock(sectionKey, source.type, {}, [])
        : createSection(hook, source.type, {}, []);
    const names = new Set(node.fields.map((field) => field.name));
    node.values = Object.fromEntries(Object.entries(source.values ?? {}).filter(([name]) => names.has(name)));
    node.name = 'string' === typeof source.name ? source.name : null;
    node.visible = false !== source.visible;
    if ('block' === node.kind) {
        node.bindings = { ...(source.bindings ?? {}) };
    }
    node.children = (source.children ?? [])
        .map((child) => recreate(child, childTypes(node), 'block' === node.kind ? sectionKey : node.key))
        .filter(Boolean);

    return node;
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
    const block = (node) => ({ id: node.id, type: node.type, visible: node.visible, values: node.values, label: node.name, bindings: node.bindings, blocks: node.children.map(block) });
    const serialize = (node) => ({
        id: node.id,
        type: node.type,
        visible: node.visible,
        values: node.values,
        label: node.name,
        blocks: 'custom' === node.kind ? node.children.map(block) : undefined,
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
    const url = ui.resource ? `${config.state}?resource=${encodeURIComponent(ui.resource)}` : config.state;
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        setStatus(404 === response.status ? t('nothing_to_preview') : t('load_failed'));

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
    ui.renaming = false;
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
    const copy = recreate(entry.node, [entry.node.type], sectionKeyOf(entry), entry.node.hook);
    entry.list.splice(entry.index + 1, 0, copy);
    ui.selected = scrollAfterRefresh = copy.key;
    commit(entry.group);
}

function renameNode(key, name) {
    const entry = find(key);
    ui.renaming = false;
    if (entry) {
        entry.node.name = name.trim().slice(0, 64) || null;
        commit(entry.group);
    }
}

function copyNode(key) {
    const entry = find(key);
    if (entry && !isCore(entry.node)) {
        storage(localStorage, CLIPBOARD_KEY, JSON.stringify(entry.node));
    }
}

function clipboard() {
    try {
        const node = JSON.parse(storage(localStorage, CLIPBOARD_KEY) ?? 'null');

        return node && 'object' === typeof node && 'string' === typeof node.type ? node : null;
    } catch {
        return null;
    }
}

// Where the copied node would go: inside the selected container, or right after the selected sibling.
function pasteTarget(key) {
    const source = clipboard();
    const entry = key ? find(key) : null;
    if (!source) {
        return null;
    }
    if ('block' !== source.kind) {
        const group = entry?.group ?? state.groups.find((item) => 'template' === item.code);
        const atRoot = entry && 0 === entry.parents.length;

        return group && state.sectionTypes[source.type]?.root ? { source, group, list: group.nodes, index: atRoot ? entry.index + 1 : group.nodes.length, hook: group.hook, allowed: [source.type] } : null;
    }
    if (!entry) {
        return null;
    }
    if (!isCore(entry.node) && childTypes(entry.node).includes(source.type)) {
        return { source, group: entry.group, list: entry.node.children, index: entry.node.children.length, section: sectionKeyOf(entry), parent: entry.node, allowed: childTypes(entry.node) };
    }
    if (entry.parent && !isCore(entry.parent) && childTypes(entry.parent).includes(source.type)) {
        return { source, group: entry.group, list: entry.list, index: entry.index + 1, section: sectionKeyOf(entry), allowed: childTypes(entry.parent) };
    }

    return null;
}

function pasteNode(key) {
    const target = pasteTarget(key);
    const copy = target && recreate(target.source, target.allowed, target.section ?? null, target.hook ?? null);
    if (!copy) {
        return;
    }
    target.list.splice(target.index, 0, copy);
    if (target.parent) {
        ui.expanded.add(target.parent.key);
    }
    ui.selected = scrollAfterRefresh = copy.key;
    commit(target.group);
}

// Moves a block into another container of the page.
function transferNode(key, parentKey, index) {
    const from = find(key);
    const parent = find(parentKey);
    if (!from || !parent || 'block' !== from.node.kind || parent.node === from.node || parent.parents.includes(from.node)) {
        return;
    }
    const moved = recreate(from.node, childTypes(parent.node), sectionKeyOf(parent));
    if (!moved) {
        return;
    }
    const target = parent.node.children;
    const at = from.list === target && from.index < index ? index - 1 : index;
    from.list.splice(from.index, 1);
    target.splice(Math.min(at, target.length), 0, moved);
    ui.expanded.add(parentKey);
    ui.selected = moved.key;
    dirtyHooks.add(parent.group.hook);
    commit(from.group);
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
    const child = isCore(entry.node) ? createSection(entry.node.childHook, type) : createBlock(sectionKeyOf(entry), type);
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
    els.sidebar.replaceChildren(...('theme' === ui.tab ? themePanel() : treePanel()).filter(Boolean));
}

function treePanel() {
    const page = config.pages.find((item) => item.code === config.page);

    return [
        h('h2', { class: 'te-panel-title' }, page.label),
        state.previewResource && h('button', { type: 'button', class: 'te-resource', 'data-action': 'pick-resource', title: t('change') },
            h('span', { class: 'te-row-icon', html: icon(LINK_ICONS[state.previewResource.type]) }),
            h('span', { class: 'te-resource-text' }, h('small', {}, t('preview_with')), h('strong', {}, state.previewResource.label)),
            h('span', { class: 'te-row-icon', html: icon('tabler:pencil') }),
        ),
        ...state.groups.map((group) => h('section', { class: 'te-group' },
            h('h3', { class: 'te-group-title' }, group.label),
            h('ul', { class: 'te-tree' }, ...group.nodes.flatMap((node) => treeRows(node, 0))),
            h('button', { type: 'button', class: 'te-add', 'data-action': 'add-section', 'data-group': group.code, html: icon('tabler:circle-plus') }, h('span', {}, t('add_section'))),
        )),
    ];
}

function treeRows(node, depth) {
    const expandable = node.children.length > 0 || acceptsChildren(node);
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
        h('span', { class: 'te-row-label' }, displayName(node), detail && h('em', {}, ` – ${detail}`)),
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
    // Only blocks of the page template can show data of the page: header and footer are shared.
    const bindings = 'block' === node.kind && 'template' === group.code && state.sources.length > 0 ? node.bindings : null;
    const controls = node.fields.map((field) => fieldControl(field, node.values, node.defaults, () => commit(group, {
        tag: `${node.key}:${field.name}`,
        sidebar: ['text', 'title', 'label'].includes(field.name),
        inspector: false,
    }), bindings));

    const title = ui.renaming
        ? h('input', { class: 'form-control form-control-sm te-inspector-title', type: 'text', maxlength: 64, placeholder: node.label, 'aria-label': t('rename') })
        : h('span', { class: 'te-inspector-title', title: displayName(node) }, displayName(node));
    if (ui.renaming) {
        title.value = node.name ?? '';
        title.addEventListener('keydown', (event) => {
            if ('Enter' === event.key) {
                renameNode(node.key, title.value);
            } else if ('Escape' === event.key) {
                event.stopPropagation();
                ui.renaming = false;
                renderInspector();
            }
        });
        title.addEventListener('blur', () => ui.renaming && renameNode(node.key, title.value));
    }

    els.inspector.replaceChildren(
        h('div', { class: 'te-inspector-head' },
            h('span', { class: 'te-row-icon', html: icon(node.icon ?? ('block' === node.kind ? 'tabler:square' : 'tabler:section')) }),
            title,
            h('button', { type: 'button', class: 'te-icon-btn', 'data-te-node-menu': '', title: t('more'), 'aria-label': t('more'), 'aria-haspopup': 'true', html: icon('tabler:dots'), onclick: (event) => { event.stopPropagation(); popover ? closePopover() : openNodeMenu(event.currentTarget, node.key); } }),
            h('button', { type: 'button', class: 'te-icon-btn', title: t('close'), 'aria-label': t('close'), html: icon('tabler:x'), onclick: () => select(null) }),
        ),
        h('div', { class: 'te-inspector-body' },
            ...(controls.length > 0 ? controls : [h('p', { class: 'te-empty' }, isCore(node) ? t('core_no_settings') : t('no_settings'))]),
            !isCore(node) && h('button', { type: 'button', class: 'te-remove', html: icon('tabler:trash'), onclick: () => removeNode(node.key) }, h('span', {}, t('block' === node.kind ? 'remove_block' : 'remove_section'))),
        ),
    );
    if (ui.renaming) {
        title.focus();
        title.select();
    }
}

function openNodeMenu(anchor, key) {
    const entry = find(key);
    if (!entry) {
        return;
    }
    const { node } = entry;
    const item = (label, iconName, action, attributes = {}) => h('button', { type: 'button', class: 'te-picker-item', html: icon(iconName), onclick: () => { closePopover(); action(); }, ...attributes }, label);

    openPopover(anchor, [
        !isCore(node) && item(t('duplicate'), 'tabler:copy', () => duplicateNode(key)),
        item(t('rename'), 'tabler:pencil', () => { ui.renaming = true; renderInspector(); }),
        !isCore(node) && item(t('copy'), 'tabler:clipboard', () => copyNode(key)),
        item(t('paste'), 'tabler:clipboard-plus', () => pasteNode(key), { disabled: null === pasteTarget(key) }),
        item(node.visible ? t('hide') : t('show'), node.visible ? 'tabler:eye-off' : 'tabler:eye', () => toggleVisible(key)),
        !isCore(node) && item(t('remove'), 'tabler:trash', () => removeNode(key), { class: 'te-picker-item is-danger' }),
    ], { placement: 'bottom-end', className: 'te-menu' });
}

// One control per field type. It writes straight into `values` and calls onChange.
function fieldControl(field, values, defaults, onChange, bindings = null) {
    if ('header' === field.type) {
        return h('h4', { class: 'te-field-header' }, field.label);
    }
    if (bindings && ['text', 'textarea', 'richtext'].includes(field.type)) {
        return bindableControl(field, values, defaults, onChange, bindings);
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
        case 'richtext':
            return h('div', { class: 'te-field' }, label, richTextControl(id, field, values, set));
        case 'image':
            label.removeAttribute('for');

            return h('div', { class: 'te-field' }, label, imageControl(field, values, set));
        case 'link':
            return h('div', { class: 'te-field' }, label, linkControl(id, field, values, set));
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

// A text field that can show data of the page instead of fixed content.
function bindableControl(field, values, defaults, onChange, bindings) {
    const change = (binding) => {
        if (binding) {
            bindings[field.name] = binding;
        } else {
            delete bindings[field.name];
        }
        onChange();
        renderSidebar();
        renderInspector();
    };
    const connect = h('button', { type: 'button', class: 'te-icon-btn te-bind-btn', 'data-te-keep-popover': '', title: t('connect_source'), 'aria-label': t('connect_source'), html: icon('tabler:database') });
    connect.addEventListener('click', (event) => {
        event.stopPropagation();
        const items = state.sources.flatMap((source) => source.fields.map((item) => ({ code: item.name, label: item.label, icon: 'tabler:database', category: source.label })));
        popover ? closePopover() : openPopover(connect, pickerContent(items, { placeholder: t('search_resource'), onPick: change }), { placement: 'bottom-end' });
    });

    const bound = bindings[field.name];
    const source = bound && state.sources.flatMap((item) => item.fields.map((sourceField) => ({ ...sourceField, source: item.label }))).find((item) => item.name === bound);
    const control = fieldControl(field, values, defaults, onChange);
    control.querySelector('label').after(connect);
    control.classList.add('te-field--bindable');
    if (!bound) {
        return control;
    }

    return h('div', { class: 'te-field te-field--bindable' },
        h('label', {}, field.label),
        connect,
        h('div', { class: 'te-chip' },
            h('span', { class: 'te-row-icon', html: icon('tabler:database') }),
            h('span', { class: 'te-chip-label' }, source ? `${source.source} · ${source.label}` : bound),
            h('button', { type: 'button', title: t('disconnect_source'), 'aria-label': t('disconnect_source'), html: icon('tabler:x'), onclick: () => change(null) }),
        ),
    );
}

function richTextControl(id, field, values, set) {
    const editor = h('div', { id, class: 'te-rich-editor', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': field.label });
    editor.innerHTML = cleanHtml(values[field.name] ?? '');
    const sync = () => set(cleanHtml(editor.innerHTML));
    const run = (command, value = null) => {
        editor.focus();
        document.execCommand(command, false, value);
        sync();
    };

    // The link is typed in a row of its own: the selection is kept while the input has the focus.
    let range = null;
    const url = h('input', { class: 'form-control', type: 'text', placeholder: t('url_placeholder'), 'aria-label': t('link') });
    const linkRow = h('div', { class: 'te-rich-link', hidden: true }, url, h('button', { type: 'button', class: 'te-icon-btn', title: t('done'), 'aria-label': t('done'), html: icon('tabler:check') }));
    const applyLink = () => {
        linkRow.hidden = true;
        if (!range) {
            return;
        }
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
        run(URL_PATTERN.test(url.value.trim()) ? 'createLink' : 'unlink', url.value.trim());
    };
    url.addEventListener('keydown', (event) => {
        if ('Enter' === event.key) {
            event.preventDefault();
            applyLink();
        } else if ('Escape' === event.key) {
            event.stopPropagation();
            linkRow.hidden = true;
        }
    });
    linkRow.lastChild.addEventListener('click', applyLink);

    const tools = [
        ['bold', 'tabler:bold', () => run('bold')],
        ['italic', 'tabler:italic', () => run('italic')],
        ['underline', 'tabler:underline', () => run('underline')],
        ['link', 'tabler:link', () => {
            const selection = window.getSelection();
            range = selection.rangeCount > 0 && editor.contains(selection.anchorNode) ? selection.getRangeAt(0).cloneRange() : null;
            url.value = selection.anchorNode?.parentElement?.closest('a')?.getAttribute('href') ?? '';
            linkRow.hidden = false;
            url.focus();
        }],
        ['subheading', 'tabler:h-2', () => run('formatBlock', 'H3' === document.queryCommandValue('formatBlock').toUpperCase() ? 'P' : 'H3')],
        ['bullet_list', 'tabler:list', () => run('insertUnorderedList')],
        ['numbered_list', 'tabler:list-numbers', () => run('insertOrderedList')],
        ['clear_format', 'tabler:clear-formatting', () => { run('removeFormat'); run('formatBlock', 'P'); }],
    ];
    const toolbar = h('div', { class: 'te-rich-toolbar', role: 'toolbar' }, ...tools.map(([name, iconName, action]) => {
        const button = h('button', { type: 'button', class: 'te-icon-btn', title: t(name), 'aria-label': t(name), html: icon(iconName) });
        // mousedown would take the selection away from the text.
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', action);

        return button;
    }));

    editor.addEventListener('focus', () => document.execCommand('defaultParagraphSeparator', false, 'p'));
    editor.addEventListener('input', sync);
    editor.addEventListener('paste', (event) => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });

    return h('div', { class: 'te-rich' }, toolbar, linkRow, editor);
}

function imageControl(field, values, set) {
    const box = h('div', { class: 'te-image' });
    const paint = () => {
        const value = values[field.name];
        const pick = () => openImagePicker(value, (url) => { set(url); paint(); });
        box.replaceChildren(...[
            value
                ? h('button', { type: 'button', class: 'te-image-thumb', title: t('change'), onclick: pick }, h('img', { src: value, alt: '' }))
                : h('button', { type: 'button', class: 'te-image-thumb is-empty', html: icon('tabler:photo'), onclick: pick }, h('span', {}, t('image_select'))),
            value && h('div', { class: 'te-image-actions' },
                h('button', { type: 'button', class: 'btn btn-sm', onclick: pick }, t('change')),
                h('button', { type: 'button', class: 'btn btn-sm', onclick: () => { set(undefined); paint(); } }, t('image_remove')),
            ),
        ].filter(Boolean));
    };
    paint();

    return box;
}

// Library of uploaded images, with upload and the option of pasting a URL.
function openImagePicker(current, onPick) {
    let items = [];
    let selected = current ?? null;
    const grid = h('div', { class: 'te-media-grid' });
    const search = h('input', { class: 'form-control', type: 'search', placeholder: t('image_search'), 'aria-label': t('image_search') });
    const url = h('input', { class: 'form-control', type: 'text', placeholder: t('image_url'), 'aria-label': t('image_url') });
    const message = h('p', { class: 'te-empty', role: 'status' });
    const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif,image/avif', hidden: true });
    const done = h('button', { type: 'button', class: 'btn btn-primary btn-sm' }, t('done'));
    const close = () => backdrop.remove();
    const paint = () => {
        const matches = items.filter((item) => item.name.toLowerCase().includes(search.value.trim().toLowerCase()));
        grid.replaceChildren(...matches.map((item) => h('button', { type: 'button', class: `te-media-item${item.url === selected ? ' is-selected' : ''}`, title: item.name, 'data-url': item.url }, h('img', { src: item.url, alt: item.name, loading: 'lazy' }))));
        message.textContent = 0 === matches.length ? ('' === search.value ? t('image_empty') : t('no_results')) : '';
        done.disabled = !selected && !/^(https?:\/\/|\/)/i.test(url.value.trim());
    };
    const pick = () => {
        const typed = url.value.trim();
        const value = /^(https?:\/\/|\/)/i.test(typed) ? typed : selected;
        if (value) {
            close();
            onPick(value);
        }
    };
    grid.addEventListener('click', (event) => {
        const item = event.target.closest('.te-media-item');
        if (item) {
            selected = item.dataset.url;
            url.value = '';
            paint();
        }
    });
    grid.addEventListener('dblclick', pick);
    search.addEventListener('input', paint);
    url.addEventListener('input', paint);
    done.addEventListener('click', pick);
    file.addEventListener('change', async () => {
        if (!file.files[0]) {
            return;
        }
        message.textContent = t('image_uploading');
        const body = new FormData();
        body.append('file', file.files[0]);
        file.value = '';
        try {
            const response = await fetch(config.media, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-Token': config.csrf }, body });
            if (!response.ok) {
                throw new Error(`Upload answered ${response.status}`);
            }
            const item = await response.json();
            items = [item, ...items.filter((other) => other.url !== item.url)];
            selected = item.url;
            paint();
        } catch (error) {
            console.error(error);
            message.textContent = t('image_upload_failed');
        }
    });

    const backdrop = h('div', { class: 'te-backdrop', onclick: (event) => event.target === backdrop && close() },
        h('div', { class: 'te-dialog te-dialog--wide', role: 'dialog', 'aria-label': t('image_library') },
            h('div', { class: 'te-dialog-head' }, t('image_library'), h('button', { type: 'button', class: 'te-icon-btn', 'aria-label': t('close'), html: icon('tabler:x'), onclick: close })),
            h('div', { class: 'te-media-bar' }, search, h('button', { type: 'button', class: 'btn btn-sm', html: icon('tabler:upload'), onclick: () => file.click() }, h('span', {}, t('image_upload'))), file),
            h('div', { class: 'te-media-body' }, grid, message),
            h('div', { class: 'te-media-foot' }, url, h('button', { type: 'button', class: 'btn btn-sm', onclick: close }, t('cancel')), done),
        ),
    );
    els.layer.append(backdrop);
    paint();
    search.focus();
    fetch(config.media, { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : { items: [] }))
        .then((data) => { items = data.items; paint(); })
        .catch(console.error);
}

async function searchLinks(type, query) {
    const response = await fetch(`${config.links}?type=${type}&q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? (await response.json()).items : [];
}

// The name of what a stored link points to, asked once.
function linkLabel(value, onReady) {
    if ('home' === value) {
        return t('link_home');
    }
    if (!linkLabels.has(value)) {
        linkLabels.set(value, null);
        fetch(`${config.links}?value=${encodeURIComponent(value)}`, { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : { label: null }))
            .then((data) => { linkLabels.set(value, data.label ?? value); onReady(); })
            .catch(console.error);
    }

    return linkLabels.get(value) ?? '…';
}

// A URL typed by hand, or a product, category or page picked from a search.
function linkControl(id, field, values, set) {
    const box = h('div', { class: 'te-link' });
    const choose = (value, label = null) => {
        if (label) {
            linkLabels.set(value, label);
        }
        closePopover();
        set(value);
        paint();
    };
    const menu = (input, type = null) => {
        const list = h('div', { class: 'te-picker-items' });
        const row = (label, iconName, onclick) => h('button', { type: 'button', class: 'te-picker-item', html: icon(iconName), onclick }, label);
        const results = (items, kind) => items.map((item) => row(item.label, LINK_ICONS[kind], () => choose(item.value, item.label)));
        const fill = async () => {
            const query = URL_PATTERN.test(input.value.trim()) ? '' : input.value.trim();
            if (null === type && '' === query) {
                list.replaceChildren(row(t('link_home'), LINK_ICONS.home, () => choose('home')), ...LINK_TYPES.map((kind) => row(t(`link_${kind}`), LINK_ICONS[kind], () => menu(input, kind))));

                return;
            }
            const kinds = null === type ? LINK_TYPES : [type];
            const found = await Promise.all(kinds.map((kind) => searchLinks(kind, query)));
            const rows = found.flatMap((items, index) => results(items, kinds[index]));
            list.replaceChildren(
                ...(null === type ? [] : [row(t('back'), 'tabler:chevron-left', () => menu(input))]),
                ...(rows.length > 0 ? rows : [h('p', { class: 'te-empty p-2' }, t('no_results'))]),
            );
        };
        input.oninput = () => {
            const value = input.value.trim();
            set(URL_PATTERN.test(value) ? value : undefined);
            fill();
        };
        openPopover(input, [h('div', { class: 'te-picker-list' }, list)], { placement: 'below', focus: false, className: 'te-popover--fill' });
        fill();
    };
    const paint = () => {
        const value = values[field.name];
        if ('string' === typeof value && REFERENCE_PATTERN.test(value)) {
            const chipLabel = h('span', { class: 'te-chip-label' }, linkLabel(value, () => { chipLabel.textContent = linkLabels.get(value); }));
            box.replaceChildren(h('div', { class: 'te-chip' },
                h('span', { class: 'te-row-icon', html: icon(LINK_ICONS[value.split(':')[0]]) }),
                chipLabel,
                h('button', { type: 'button', title: t('link_remove'), 'aria-label': t('link_remove'), html: icon('tabler:x'), onclick: () => { set(undefined); paint(); box.querySelector('input')?.focus(); } }),
            ));

            return;
        }
        const input = h('input', { id, class: 'form-control', type: 'text', placeholder: t('link_placeholder'), autocomplete: 'off', 'data-te-keep-popover': '' });
        input.value = value ?? '';
        input.addEventListener('focus', () => menu(input));
        input.addEventListener('keydown', (event) => {
            if ('Enter' === event.key) {
                closePopover();
            }
        });
        box.replaceChildren(input);
    };
    paint();

    return box;
}

// The product, category or page the template is previewed with.
function openResourcePicker(anchor) {
    const type = state.previewResource.type;
    const list = h('div', { class: 'te-picker-items' });
    const search = h('input', { class: 'form-control', type: 'search', placeholder: t('search_resource'), 'aria-label': t('search_resource') });
    const fill = async () => {
        const items = await searchLinks(type, search.value.trim());
        list.replaceChildren(...(items.length > 0
            ? items.map((item) => h('button', { type: 'button', class: 'te-picker-item', 'data-value': item.value, html: icon(LINK_ICONS[type]) }, item.label))
            : [h('p', { class: 'te-empty p-2' }, t('no_results'))]));
    };
    search.addEventListener('input', fill);
    list.addEventListener('click', async (event) => {
        const item = event.target.closest('.te-picker-item');
        if (!item) {
            return;
        }
        closePopover();
        ui.resource = item.dataset.value.slice(type.length + 1);
        storage(sessionStorage, RESOURCE_KEY, ui.resource);
        await flush();
        await load();
    });
    openPopover(anchor, [h('div', { class: 'te-picker-list' }, h('div', { class: 'te-picker-search', html: icon('tabler:search') }, search), list)], { placement: 'right' });
    fill();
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
        nodes[node.key] = { label: displayName(node), canRemove: !isCore(node), canDuplicate: !isCore(node), canMoveUp: index > 0, canMoveDown: index < list.length - 1 };
    }
    post({ type: 'te:meta', nodes, accent: getComputedStyle(root).getPropertyValue('--tblr-primary').trim() || '#206bc4', scale: previewScale, titles: { up: t('move_up'), down: t('move_down'), duplicate: t('duplicate'), toggle: t('hide'), remove: t('remove') } });
}

// --- popovers --------------------------------------------------------------------------------

function closePopover() {
    popover?.remove();
    popover = null;
}

function openPopover(anchor, content, { placement = 'bottom', className = '', focus = true } = {}) {
    closePopover();
    popover = h('div', { class: `te-popover ${className}`, role: 'dialog' }, ...content);
    els.layer.append(popover);

    const rect = anchor.getBoundingClientRect();
    const clamp = (value, max) => Math.max(8, Math.min(value, max));
    if ('below' === placement) {
        popover.style.width = `${rect.width}px`;
    }
    const left = 'right' === placement ? rect.right + 12 : ('bottom-end' === placement ? rect.right - popover.offsetWidth : ('below' === placement ? rect.left : rect.left + rect.width / 2 - popover.offsetWidth / 2));
    const top = 'right' === placement ? rect.top - 48 : rect.bottom + 6;
    popover.style.left = `${clamp(left, window.innerWidth - popover.offsetWidth - 8)}px`;
    popover.style.top = `${clamp(top, window.innerHeight - popover.offsetHeight - 8)}px`;
    if (focus) {
        popover.querySelector('input')?.focus();
    }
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
        ? nestedTypes().map(([code, type]) => [code, { ...type, category: null }])
        : childTypes(node).map((code) => [code, state.blockTypes[code]]);

    openPopover(anchor, pickerContent(typeItems(entries), {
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
    } else if ('pick-resource' === action) {
        popover ? closePopover() : openResourcePicker(event.target.closest('[data-action]'));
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

const clearDropMarks = () => els.sidebar.querySelectorAll('.is-drop-before, .is-drop-after, .is-drop-inside').forEach((row) => row.classList.remove('is-drop-before', 'is-drop-after', 'is-drop-inside'));

els.sidebar.addEventListener('dragstart', (event) => {
    const row = event.target.closest?.('.te-row');
    if (!row) {
        return;
    }
    drag = { key: row.dataset.key, target: null, mode: null };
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
    drag.target = null;
    if (!from || !to || from.node === to.node || to.parents.includes(from.node)) {
        return;
    }

    // Sections move among their siblings; a block also goes into any container that accepts its type.
    const block = 'block' === from.node.kind;
    const beside = from.list === to.list || (block && to.parent && !isCore(to.parent) && childTypes(to.parent).includes(from.node.type));
    const inside = block && !isCore(to.node) && childTypes(to.node).includes(from.node.type);
    const bounds = row.getBoundingClientRect();
    const position = (event.clientY - bounds.top) / bounds.height;
    if (inside && (!beside || (position > 0.3 && position < 0.7))) {
        drag.mode = 'inside';
    } else if (beside) {
        drag.mode = position > 0.5 ? 'after' : 'before';
    } else {
        return;
    }
    event.preventDefault();
    drag.target = to.node.key;
    row.classList.add(`is-drop-${drag.mode}`);
});
els.sidebar.addEventListener('drop', (event) => {
    event.preventDefault();
    const from = drag?.target ? find(drag.key) : null;
    const to = from ? find(drag.target) : null;
    if (!to) {
        return;
    }
    if ('inside' === drag.mode) {
        transferNode(drag.key, to.node.key, to.node.children.length);
    } else if (from.list === to.list) {
        moveNode(drag.key, to.index + ('after' === drag.mode ? 1 : 0) - (from.index < to.index ? 1 : 0));
    } else {
        transferNode(drag.key, to.parent.key, to.index + ('after' === drag.mode ? 1 : 0));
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
    if (popover && !popover.contains(event.target) && !event.target.closest('[data-action^="add-"], [data-action="pick-resource"], [data-te-more], [data-te-page-btn], [data-te-node-menu], [data-te-keep-popover]')) {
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
    } else if (ctrl && !typing && 'd' === key && ui.selected) {
        duplicateNode(ui.selected);
    } else if (ctrl && !typing && 'c' === key && ui.selected && '' === String(window.getSelection())) {
        copyNode(ui.selected);
    } else if (ctrl && !typing && 'v' === key && pasteTarget(ui.selected)) {
        pasteNode(ui.selected);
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
    const typing = event.target.matches?.('input, textarea, select, [contenteditable="true"]');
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

ui.resource = storage(sessionStorage, RESOURCE_KEY);

load();
