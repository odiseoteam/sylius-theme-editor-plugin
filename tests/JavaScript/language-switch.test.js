import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { find } from '../../assets/admin/theme-editor/tree.js';
import { createEditor } from './editor.js';

describe('changing language', () => {
    let current;
    const open = async (options) => {
        current = createEditor(options);
        await current.editor.load();

        return current;
    };

    beforeEach(() => sessionStorage.clear());

    afterEach(() => {
        current?.editor.disconnect();
        vi.unstubAllGlobals();
    });

    it('starts in the default language and names it', async () => {
        const { editor, element, requests } = await open();

        expect(editor.language).toEqual({ locale: 'en_US', defaultLocale: 'en_US' });
        expect(requests[0].locale).toBe('en_US');
        expect(element('locale-btn').hidden).toBe(false);
        expect(element('locale-label').textContent).toBe('English');
    });

    it('offers nothing when the channel has one language', async () => {
        const { element } = await open({ locales: ['en_US'] });

        expect(element('locale-btn').hidden).toBe(true);
    });

    it('loads the state and the preview of the other one, and remembers it', async () => {
        const { editor, element } = await open();
        await editor.switchLocale('es_ES');

        expect(editor.language.locale).toBe('es_ES');
        expect(element('locale-label').textContent).toBe('Spanish');
        expect(element('frame').src).toBe('about:blank#es_ES');

        editor.disconnect();
        const again = await open();
        expect(again.requests[0].locale).toBe('es_ES');
    });

    it('saves what is pending first, in the language it was written', async () => {
        const { editor, requests } = await open();
        find(editor.state, 'page|hero1|heading1').node.values.text = 'Changed';
        editor.commit(['page']);

        await editor.switchLocale('es_ES');

        expect(requests.map(({ method, locale }) => `${method} ${locale}`)).toEqual(['GET en_US', 'PUT en_US', 'GET es_ES']);
    });

    it('stays when what is pending cannot be saved', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const { editor } = await open({ answers: { draft: 500 } });
        find(editor.state, 'page|hero1|heading1').node.values.text = 'Changed';
        editor.commit(['page']);

        await editor.switchLocale('es_ES');

        expect(editor.language.locale).toBe('en_US');
        expect(find(editor.state, 'page|hero1|heading1').node.values.text).toBe('Changed');
    });

    it('stays, with its state, when the page has nothing in that language', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const { editor, element } = await open({ answers: { es_ES: 404 } });
        const { state } = editor;
        find(state, 'page|hero1|heading1').node.translations = { es_ES: { text: 'Profundo' } };
        editor.ui.expanded = new Set(['page|hero1', 'page|hero1|group1']);

        await editor.switchLocale('es_ES');

        expect(element('sidebar').textContent).toContain('Deep');
        expect(element('sidebar').textContent).not.toContain('Profundo');

        expect(editor.language.locale).toBe('en_US');
        expect(editor.state).toBe(state);
        expect(element('locale-label').textContent).toBe('English');
        expect(element('status').textContent).toBe('Nothing in Spanish');
    });

    it('opens the default one when the remembered one has nothing to show', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await open().then(({ editor }) => editor.switchLocale('es_ES'));
        current.editor.disconnect();

        const { editor, element } = await open({ answers: { es_ES: 404 } });

        expect(editor.language.locale).toBe('en_US');
        expect(editor.state).not.toBeNull();
        expect(element('locale-label').textContent).toBe('English');
        expect(element('status').textContent).toBe('Nothing in Spanish');
    });

    it('forgets a language the channel does not have anymore', async () => {
        await open().then(({ editor }) => editor.switchLocale('es_ES'));
        current.editor.disconnect();

        const { requests } = await open({ locales: ['en_US'] });

        expect(requests[0].locale).toBe('en_US');
    });

    it('takes the language the server answered in', async () => {
        // The other one was removed from the channel while the editor was open.
        const { editor, element } = await open({ answers: { es_ES: { locale: 'en_US' } } });

        await editor.switchLocale('es_ES');

        expect(editor.language.locale).toBe('en_US');
        expect(element('locale-label').textContent).toBe('English');
    });

    it('keeps what was selected', async () => {
        const { editor } = await open();
        editor.select('page|hero1|heading1');

        await editor.switchLocale('es_ES');

        expect(editor.ui.selected).toBe('page|hero1|heading1');
    });
});
