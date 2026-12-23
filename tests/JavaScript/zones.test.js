import { describe, expect, it } from 'vitest';
import { serializeZones, ZoneTracker } from '../../assets/admin/theme-editor/zones.js';
import { createState } from './state.js';

describe('zones', () => {
    it('gives every hook of the page with its sections, nested hooks included', () => {
        const zones = serializeZones(createState());

        expect(Object.keys(zones)).toEqual(['header', 'page', 'page.info']);
        expect(zones['page.info'].map((section) => section.id)).toEqual(['price']);
        expect(zones.page[0]).toEqual({ id: 'info', type: null, visible: true, values: {}, translations: {}, label: null });
    });

    it('sends the whole tree of blocks of an added section', () => {
        const [, hero] = serializeZones(createState()).page;

        expect(hero.blocks[0].blocks[0]).toEqual({ id: 'heading1', type: 'heading', visible: true, values: { text: 'Deep' }, translations: {}, label: null, bindings: {}, blocks: [] });
    });
});

describe('zone tracker', () => {
    const create = () => {
        const state = { ...createState(), revisions: { header: 'h1', page: 'p1', 'page.info': '', '@theme': 't1' } };

        return { state, tracker: new ZoneTracker(state) };
    };

    it('finds nothing to save on a page nobody touched', () => {
        expect(create().tracker.changes()).toBeNull();
    });

    it('a theme setting sends the theme and no section', () => {
        const { state, tracker } = create();
        state.theme.values.primary = '#ff0000';

        expect(tracker.changes()).toEqual({ theme: { revision: 't1', values: { primary: '#ff0000' } } });
    });

    it('sends only the zone that changed, from the revision it was loaded with', () => {
        const { state, tracker } = create();
        state.groups[1].nodes[0].children[0].visible = false;

        const { zones, theme } = tracker.changes();

        expect(Object.keys(zones)).toEqual(['page.info']);
        expect(zones['page.info'].revision).toBe('');
        expect(zones['page.info'].sections[0].visible).toBe(false);
        expect(theme).toBeUndefined();
    });

    it('looking at a language is not a change, writing in it is', () => {
        const { state, tracker } = create();
        const heading = state.groups[1].nodes[1].children[0].children[0];

        heading.translations.es_ES = {};
        expect(tracker.changes()).toBeNull();

        heading.translations.es_ES.text = 'Profundo';
        const { zones } = tracker.changes();
        expect(Object.keys(zones)).toEqual(['page']);
        expect(zones.page.sections[1].blocks[0].blocks[0].translations).toEqual({ es_ES: { text: 'Profundo' } });
    });

    it('what was saved is not sent again, and the next change starts from its revision', () => {
        const { state, tracker } = create();
        state.theme.values.primary = '#ff0000';
        tracker.saved(tracker.changes(), { '@theme': 't2' });
        expect(tracker.changes()).toBeNull();

        state.theme.values.primary = '#00ff00';
        expect(tracker.changes().theme.revision).toBe('t2');
    });

    it('a change made while saving is still pending afterwards', () => {
        const { state, tracker } = create();
        state.theme.values.primary = '#ff0000';
        const sent = tracker.changes();
        state.theme.values.primary = '#00ff00';

        tracker.saved(sent, { '@theme': 't2' });

        expect(tracker.changes()).toEqual({ theme: { revision: 't2', values: { primary: '#00ff00' } } });
    });

    it('keeping mine saves from the current revision', () => {
        const { state, tracker } = create();
        state.theme.values.primary = '#ff0000';

        tracker.rebase({ '@theme': 'theirs' });

        expect(tracker.changes().theme.revision).toBe('theirs');
    });

    it('tells the revision of everything on screen', () => {
        const { state, tracker } = create();
        state.theme.values.primary = '#ff0000';
        tracker.saved(tracker.changes(), { '@theme': 't2' });

        expect(tracker.revisions).toEqual({ header: 'h1', page: 'p1', 'page.info': '', '@theme': 't2' });
    });

    it('keeping mine saves it again even when it had been saved', () => {
        // Someone discarded the draft after it was saved.
        const { state, tracker } = create();
        state.theme.values.primary = '#ff0000';
        tracker.saved(tracker.changes(), { '@theme': 't2' });

        tracker.rebase({ '@theme': '', page: 'theirs' });

        const { theme, zones } = tracker.changes();
        expect(theme).toEqual({ revision: '', values: { primary: '#ff0000' } });
        expect(zones.page.revision).toBe('theirs');
        expect(Object.keys(zones)).toEqual(['page']);
    });
});
