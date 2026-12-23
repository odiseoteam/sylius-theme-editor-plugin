import { writtenTranslations } from './locales.js';

const serializeBlock = (node) => ({
    id: node.id,
    type: node.type,
    visible: node.visible,
    values: node.values,
    translations: writtenTranslations(node.translations),
    label: node.name,
    bindings: node.bindings,
    blocks: node.children.map(serializeBlock),
});

function serializeSection(node) {
    const section = { id: node.id, type: node.type, visible: node.visible, values: node.values, translations: writtenTranslations(node.translations), label: node.name };

    return 'custom' === node.kind ? { ...section, blocks: node.children.map(serializeBlock) } : section;
}

/** What the server needs of each hook of the page, the ones of core sections included. */
export function serializeZones(state) {
    const zones = {};
    const collect = (hook, nodes) => {
        zones[hook] = nodes.map(serializeSection);
        nodes.filter((node) => node.childHook).forEach((node) => collect(node.childHook, node.children));
    };
    state.groups.forEach((group) => collect(group.hook, group.nodes));

    return zones;
}

const THEME = '@theme';

/** Tells what changed since the last save, zone by zone, and from which revision each change started. */
export class ZoneTracker {
    #state;
    #revisions;
    #saved;

    constructor(state) {
        this.#state = state;
        this.#revisions = { ...state.revisions };
        this.#saved = this.#snapshot();
    }

    /** The revision of each zone on screen. */
    get revisions() {
        return { ...this.#revisions };
    }

    /** The body of the next save; null when there is nothing to save. */
    changes() {
        const zones = {};
        for (const [zone, sections] of Object.entries(serializeZones(this.#state))) {
            if (JSON.stringify(sections) !== this.#saved[zone]) {
                zones[zone] = { revision: this.#revisions[zone] ?? '', sections };
            }
        }
        const values = { ...this.#state.theme.values };
        const body = {
            ...(Object.keys(zones).length > 0 ? { zones } : {}),
            ...(JSON.stringify(values) !== this.#saved[THEME] ? { theme: { revision: this.#revisions[THEME] ?? '', values } } : {}),
        };

        // A copy: the state keeps changing while the request is on its way.
        return Object.keys(body).length > 0 ? structuredClone(body) : null;
    }

    saved({ zones = {}, theme }, revisions) {
        for (const [zone, { sections }] of Object.entries(zones)) {
            this.#saved[zone] = JSON.stringify(sections);
        }
        if (theme) {
            this.#saved[THEME] = JSON.stringify(theme.values);
        }
        Object.assign(this.#revisions, revisions);
    }

    /** The next save replaces what is stored now in these zones, saved before or not. */
    rebase(revisions) {
        Object.assign(this.#revisions, revisions);
        Object.keys(revisions).forEach((zone) => delete this.#saved[zone]);
    }

    #snapshot() {
        const zones = Object.entries(serializeZones(this.#state)).map(([zone, sections]) => [zone, JSON.stringify(sections)]);

        return Object.fromEntries([...zones, [THEME, JSON.stringify(this.#state.theme.values)]]);
    }
}
