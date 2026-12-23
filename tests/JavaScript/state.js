const heading = { label: 'Heading', icon: 'tabler:heading', fields: [{ name: 'text', type: 'text', translatable: true }, { name: 'size', type: 'range', translatable: false }], defaults: { text: 'Hello' }, blocks: [], presetBlocks: [] };

const block = (section, id, type, children = [], values = {}) => ({
    key: `${section}|${id}`, id, kind: 'block', type, label: type, name: null, visible: true, fields: heading.fields, values, translations: {}, defaults: {}, bindings: {}, children,
});

const section = (hook, id, type, children = []) => ({
    key: `${hook}|${id}`, hook, id, kind: 'custom', type, label: type, name: null, visible: true, fields: [], values: {}, translations: {}, defaults: {}, childHook: null, accepts: false, children,
});

const core = (hook, id, childHook = null, children = []) => ({
    key: `${hook}|${id}`, hook, id, kind: 'core', type: null, label: id, name: null, visible: true, fields: [], values: {}, translations: {}, defaults: {}, childHook, accepts: false, children,
});

/** A header and a page: the page has a hero that holds a group that holds a heading. */
export function createState() {
    return {
        sources: [],
        sectionTypes: {
            hero: { label: 'Hero', icon: 'tabler:photo', root: true, nested: false, fields: [], defaults: {}, blocks: ['heading', 'group'], presetBlocks: [{ type: 'group', blocks: [{ type: 'heading' }] }] },
            banner: { label: 'Banner', icon: 'tabler:photo', root: true, nested: false, fields: [], defaults: {}, blocks: ['group'], presetBlocks: [] },
        },
        blockTypes: {
            heading,
            group: { label: 'Group', icon: 'tabler:folder', fields: [], defaults: {}, blocks: ['heading', 'group'], presetBlocks: [] },
            accordion: { label: 'Accordion', icon: 'tabler:list', fields: [], defaults: {}, blocks: [], presetBlocks: [] },
        },
        groups: [
            { code: 'header', hook: 'header', nodes: [core('header', 'logo'), section('header', 'top', 'hero')] },
            {
                code: 'template',
                hook: 'page',
                nodes: [
                    core('page', 'info', 'page.info', [core('page.info', 'price')]),
                    section('page', 'hero1', 'hero', [
                        block('page|hero1', 'group1', 'group', [block('page|hero1', 'heading1', 'heading', [], { text: 'Deep' })]),
                    ]),
                ],
            },
        ],
        theme: { groups: [], values: {} },
    };
}
