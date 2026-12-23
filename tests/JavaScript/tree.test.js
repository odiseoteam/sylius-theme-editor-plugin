import { beforeEach, describe, expect, it } from 'vitest';
import { createSection, find, pasteTarget, recreate, sectionKeyOf, transferNode, walk } from '../../assets/admin/theme-editor/tree.js';
import { createState } from './state.js';

describe('tree', () => {
    let state;

    beforeEach(() => {
        state = createState();
    });

    it('finds a block however deep it is and knows its parents', () => {
        const entry = find(state, 'page|hero1|heading1');

        expect(entry.node.values.text).toBe('Deep');
        expect(entry.parents.map((parent) => parent.id)).toEqual(['hero1', 'group1']);
        expect(entry.group.code).toBe('template');
        expect(sectionKeyOf(entry)).toBe('page|hero1');
    });

    it('builds a section with the blocks it comes with, at every level', () => {
        const node = createSection(state, 'page', 'hero');

        expect(node.children[0].type).toBe('group');
        expect(node.children[0].children[0].values).toEqual({ text: 'Hello' });
        expect(node.children[0].children[0].key.startsWith(`${node.key}|`)).toBe(true);
    });

    it('duplicating a section gives every nested block a new id', () => {
        const source = find(state, 'page|hero1').node;
        const copy = recreate(state, source, ['hero'], null, 'page');
        state.groups[1].nodes.push(copy);

        const keys = [...walk(state)].map(({ node }) => node.key);

        expect(new Set(keys).size).toBe(keys.length);
        expect(copy.children[0].children[0].values.text).toBe('Deep');
    });

    it('a copy keeps the texts of every language, and they are its own', () => {
        const heading = find(state, 'page|hero1|heading1').node;
        heading.translations = { es_ES: { text: 'Profundo', size: 3, gone: 'x' }, fr_FR: { gone: 'x' } };

        const copy = recreate(state, find(state, 'page|hero1').node, ['hero'], null, 'page').children[0].children[0];
        expect(copy.translations).toEqual({ es_ES: { text: 'Profundo' } });

        copy.translations.es_ES.text = 'Otro';
        expect(heading.translations.es_ES.text).toBe('Profundo');
    });

    it('a block moved to another container keeps the texts of every language', () => {
        find(state, 'page|hero1|heading1').node.translations = { es_ES: { text: 'Profundo' } };

        const moved = transferNode(state, 'page|hero1|heading1', 'header|top', 0);

        expect(find(state, moved.selected).node.translations).toEqual({ es_ES: { text: 'Profundo' } });
    });

    it('what is copied from before there were languages can still be pasted', () => {
        const copy = recreate(state, { kind: 'block', type: 'heading', values: { text: 'Old' } }, ['heading'], 'page|hero1');

        expect(copy.translations).toEqual({});
        expect(createSection(state, 'page', 'hero').translations).toEqual({});
    });

    it('pasting drops the blocks the target does not accept', () => {
        const source = { kind: 'block', type: 'group', values: {}, children: [{ kind: 'block', type: 'accordion', values: {} }, { kind: 'block', type: 'heading', values: { text: 'Kept' } }] };

        const copy = recreate(state, source, ['group'], 'page|hero1');

        expect(copy.children.map((child) => child.type)).toEqual(['heading']);
        expect(recreate(state, source, ['heading'], 'page|hero1')).toBeNull();
    });

    it('pastes into the selected container, or after the selected sibling', () => {
        const source = { kind: 'block', type: 'heading', values: {} };

        expect(pasteTarget(state, source, 'page|hero1|group1')).toMatchObject({ index: 1, section: 'page|hero1' });
        expect(pasteTarget(state, source, 'page|hero1|heading1')).toMatchObject({ index: 1 });
        expect(pasteTarget(state, source, 'header|logo')).toBeNull();
    });

    it('a container cannot be moved into itself or into its own children', () => {
        find(state, 'page|hero1|group1').node.children.push(recreate(state, { kind: 'block', type: 'group' }, ['group'], 'page|hero1'));
        const inner = find(state, 'page|hero1|group1').node.children[1];

        expect(transferNode(state, 'page|hero1|group1', 'page|hero1|group1', 0)).toBeNull();
        expect(transferNode(state, 'page|hero1|group1', inner.key, 0)).toBeNull();
        expect(find(state, 'page|hero1|group1')).not.toBeNull();
    });

    it('moving a block between zones reports both', () => {
        const moved = transferNode(state, 'page|hero1|heading1', 'header|top', 0);

        expect(moved.hooks.sort()).toEqual(['header', 'page']);
        expect(find(state, moved.selected).node.values.text).toBe('Deep');
        expect(find(state, 'page|hero1|heading1')).toBeNull();
    });
});
