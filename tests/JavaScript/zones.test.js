import { describe, expect, it } from 'vitest';
import { serializeZones } from '../../assets/admin/theme-editor/zones.js';
import { createState } from './state.js';

describe('zones', () => {
    it('gives every hook of the page with its sections, nested hooks included', () => {
        const zones = serializeZones(createState());

        expect(Object.keys(zones)).toEqual(['header', 'page', 'page.info']);
        expect(zones['page.info'].map((section) => section.id)).toEqual(['price']);
        expect(zones.page[0]).toEqual({ id: 'info', type: null, visible: true, values: {}, label: null });
    });

    it('sends the whole tree of blocks of an added section', () => {
        const [, hero] = serializeZones(createState()).page;

        expect(hero.blocks[0].blocks[0]).toEqual({ id: 'heading1', type: 'heading', visible: true, values: { text: 'Deep' }, label: null, bindings: {}, blocks: [] });
    });
});
