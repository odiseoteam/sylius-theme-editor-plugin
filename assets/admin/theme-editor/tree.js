import { writtenTranslations } from './locales.js';

// The sections and blocks of a page, as the server describes them. Nothing here touches the DOM.

let sequence = 0;

const uid = (prefix) => `${prefix}_${Date.now().toString(36)}${(++sequence).toString(36)}${Math.random().toString(36).slice(2, 5)}`;

export const isCore = (node) => 'core' === node.kind;
export const displayName = (node) => node.name || node.label;

function* walkList(list, parents, group) {
    for (const node of list) {
        yield { node, list, parent: parents.at(-1) ?? null, parents, group };
        if (node.children) {
            yield* walkList(node.children, [...parents, node], group);
        }
    }
}

/** Every node of the page, parents first, with the list that holds it. */
export function* walk(state) {
    for (const group of state.groups) {
        yield* walkList(group.nodes, [], group);
    }
}

export function find(state, key) {
    for (const entry of walk(state)) {
        if (entry.node.key === key) {
            return { ...entry, index: entry.list.indexOf(entry.node) };
        }
    }

    return null;
}

export const rootTypes = (state) => Object.entries(state.sectionTypes).filter(([, type]) => type.root);
export const nestedTypes = (state) => Object.entries(state.sectionTypes).filter(([, type]) => type.nested);

/** The block or section types a node can hold. */
export function childTypes(state, node) {
    if ('custom' === node.kind) {
        return state.sectionTypes[node.type]?.blocks ?? [];
    }
    if ('block' === node.kind) {
        return state.blockTypes[node.type]?.blocks ?? [];
    }

    return node.accepts ? nestedTypes(state).map(([code]) => code) : [];
}

/** Blocks are keyed by the section that holds them, however deep they are. */
export const sectionKeyOf = (entry) => [...entry.parents, entry.node].find((node) => 'custom' === node.kind)?.key ?? null;

export function createBlock(state, sectionKey, type, values = null, presets = null) {
    const definition = state.blockTypes[type];
    const id = uid(type);

    return {
        key: `${sectionKey}|${id}`,
        id,
        kind: 'block',
        type,
        label: definition.label,
        name: null,
        icon: definition.icon,
        visible: true,
        fields: definition.fields,
        values: { ...definition.defaults, ...(values ?? {}) },
        translations: {},
        defaults: {},
        bindings: {},
        children: (presets ?? definition.presetBlocks).map((preset) => createBlock(state, sectionKey, preset.type, preset.values, preset.blocks)),
    };
}

export function createSection(state, hook, type, values = null, presets = null) {
    const definition = state.sectionTypes[type];
    const id = uid(type);
    const key = `${hook}|${id}`;

    return {
        key,
        hook,
        id,
        kind: 'custom',
        type,
        label: definition.label,
        name: null,
        icon: definition.icon,
        visible: true,
        fields: definition.fields,
        values: values ?? { ...definition.defaults },
        translations: {},
        defaults: {},
        childHook: null,
        accepts: false,
        children: (presets ?? definition.presetBlocks).map((preset) => createBlock(state, key, preset.type, preset.values, preset.blocks)),
    };
}

/** Rebuilds a node from the current definitions, with new ids. Null when its type cannot go there. */
export function recreate(state, source, allowed, sectionKey, hook = null) {
    if (!allowed.includes(source.type)) {
        return null;
    }
    const isBlock = 'block' === source.kind;
    const node = isBlock ? createBlock(state, sectionKey, source.type, {}, []) : createSection(state, hook, source.type, {}, []);
    const keep = (values, fields) => {
        const names = new Set(fields.map((field) => field.name));

        return Object.fromEntries(Object.entries(values ?? {}).filter(([name]) => names.has(name)));
    };
    node.values = keep(source.values, node.fields);
    const translatable = node.fields.filter((field) => field.translatable);
    node.translations = writtenTranslations(Object.fromEntries(Object.entries(source.translations ?? {}).map(([locale, values]) => [locale, keep(values, translatable)])));
    node.name = 'string' === typeof source.name ? source.name : null;
    node.visible = false !== source.visible;
    if (isBlock) {
        node.bindings = { ...(source.bindings ?? {}) };
    }
    node.children = (source.children ?? [])
        .map((child) => recreate(state, child, childTypes(state, node), isBlock ? sectionKey : node.key))
        .filter(Boolean);

    return node;
}

/** Where a copied node would go: inside the selected container, or right after the selected sibling. */
export function pasteTarget(state, source, key) {
    const entry = key ? find(state, key) : null;
    if (!source) {
        return null;
    }

    if ('block' !== source.kind) {
        const group = entry?.group ?? state.groups.find((item) => 'template' === item.code);
        if (!group || !state.sectionTypes[source.type]?.root) {
            return null;
        }
        const index = entry && 0 === entry.parents.length ? entry.index + 1 : group.nodes.length;

        return { group, list: group.nodes, index, hook: group.hook, section: null, parent: null, allowed: [source.type] };
    }

    if (!entry) {
        return null;
    }
    const section = sectionKeyOf(entry);
    const inside = childTypes(state, entry.node);
    if (!isCore(entry.node) && inside.includes(source.type)) {
        return { group: entry.group, list: entry.node.children, index: entry.node.children.length, hook: null, section, parent: entry.node, allowed: inside };
    }
    const beside = entry.parent && !isCore(entry.parent) ? childTypes(state, entry.parent) : [];
    if (beside.includes(source.type)) {
        return { group: entry.group, list: entry.list, index: entry.index + 1, hook: null, section, parent: entry.parent, allowed: beside };
    }

    return null;
}

/** Moves a block into another container of the page. Null when it cannot go there. */
export function transferNode(state, key, parentKey, index) {
    const from = find(state, key);
    const parent = find(state, parentKey);
    if (!from || !parent || 'block' !== from.node.kind || parent.node === from.node || parent.parents.includes(from.node)) {
        return null;
    }
    const moved = recreate(state, from.node, childTypes(state, parent.node), sectionKeyOf(parent));
    if (!moved) {
        return null;
    }

    const target = parent.node.children;
    const at = from.list === target && from.index < index ? index - 1 : index;
    from.list.splice(from.index, 1);
    target.splice(Math.min(at, target.length), 0, moved);

    return { hooks: [...new Set([from.group.hook, parent.group.hook])], selected: moved.key };
}
