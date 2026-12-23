import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { find } from '../../assets/admin/theme-editor/tree.js';
import { createState } from './state.js';
import { createEditor } from './editor.js';

const HEADING = 'page|hero1|heading1';

describe('the settings of a block in another language', () => {
    let editor;
    let element;

    const open = async (fields, values, translations = {}) => {
        const state = createState();
        const heading = find(state, HEADING).node;
        Object.assign(heading, { fields, values, translations });
        ({ editor, element } = createEditor({ answers: { en_US: state, es_ES: state } }));
        await editor.load();
        await editor.switchLocale('es_ES');
        editor.select(HEADING);

        return find(editor.state, HEADING).node;
    };
    const inspector = () => element('inspector');
    const type = (input, value) => {
        input.value = value;
        input.dispatchEvent(new Event('input'));
    };

    beforeEach(() => sessionStorage.clear());

    afterEach(() => {
        editor.disconnect();
        vi.unstubAllGlobals();
    });

    const text = { name: 'text', label: 'Text', type: 'text', translatable: true };
    const size = { name: 'size', label: 'Size', type: 'range', min: 1, max: 9, translatable: false };

    it('shows only what can be translated, the common text as a hint, and says so', async () => {
        await open([text, size], { text: 'Hello', size: 3 });

        expect([...inspector().querySelectorAll('label')].map((label) => label.textContent)).toEqual(['Text']);
        expect(inspector().querySelector('input').value).toBe('');
        expect(inspector().querySelector('input').placeholder).toBe('Hello');
        expect(inspector().querySelector('.te-hint').textContent).toBe('Same as in English');
        expect(inspector().querySelector('.te-language-note').textContent).toBe('Writing in Spanish');
    });

    it('writes in the language and leaves the common text alone', async () => {
        const node = await open([text], { text: 'Hello' });
        const input = inspector().querySelector('input');

        type(input, 'Hola');
        expect(node.translations).toEqual({ es_ES: { text: 'Hola' } });
        expect(node.values).toEqual({ text: 'Hello' });
        expect(element('sidebar').textContent).toContain('Hola');

        type(input, '');
        expect(node.translations).toEqual({ es_ES: {} });
        expect(element('sidebar').textContent).toContain('Hello');
    });

    it('an emptied rich text goes back to the common one', async () => {
        const node = await open([{ ...text, type: 'richtext' }], { text: '<p>Hello <b>you</b></p>' }, { es_ES: { text: '<p>Hola</p>' } });
        const area = inspector().querySelector('[contenteditable]');
        expect(area.classList.contains('is-empty')).toBe(false);

        // What a browser leaves behind.
        area.innerHTML = '<p><br></p>';
        area.dispatchEvent(new Event('input'));

        expect(node.translations).toEqual({ es_ES: {} });
        expect(area.classList.contains('is-empty')).toBe(true);
        expect(area.dataset.placeholder).toBe('Hello you');
    });

    it('shows the common image until the language has its own', async () => {
        const node = await open([{ name: 'image', label: 'Image', type: 'image', translatable: true }], { image: '/a.jpg' });

        expect(inspector().querySelector('.te-image-thumb.is-inherited img').getAttribute('src')).toBe('/a.jpg');
        expect(inspector().querySelector('.te-image').textContent).toContain('Same as in English');
        expect(node.translations.es_ES).toEqual({});
    });

    it('does not name a language that shows something else', async () => {
        // The default language has its own version: what an empty field shows is not that one.
        await open([text], { text: 'Hello' }, { en_US: { text: 'Hi' } });

        expect(inspector().querySelector('input').placeholder).toBe('Hello');
        expect(inspector().querySelector('.te-hint').textContent).toBe('empty_uses_original');
    });

    it('a choice, which is never empty, can go back to the common one', async () => {
        const field = { name: 'size', label: 'Size', type: 'segmented', options: { small: 'Small', large: 'Large' }, translatable: true };
        const node = await open([field], { size: 'small' });
        const shown = () => inspector().querySelector('[aria-checked="true"]').dataset.value;
        expect(shown()).toBe('small');

        inspector().querySelector('[data-value="large"]').click();
        expect(node.translations).toEqual({ es_ES: { size: 'large' } });

        inspector().querySelector('.te-reset').click();
        expect(node.translations).toEqual({ es_ES: {} });
        expect(shown()).toBe('small');
    });

    it('hints the common link', async () => {
        await open([{ name: 'link', label: 'Link', type: 'link', translatable: true }], { link: 'https://example.com/en' });

        expect(inspector().querySelector('input').placeholder).toBe('https://example.com/en');
    });

    it('says when there is nothing to translate', async () => {
        await open([size], { size: 3 });

        expect(inspector().querySelector('.te-empty').textContent).toBe('language_no_fields');
    });

    it('is as always in the default language', async () => {
        const node = await open([text, size], { text: 'Hello', size: 3 }, { es_ES: { text: 'Hola' } });
        await editor.switchLocale('en_US');

        expect(inspector().querySelector('.te-language-note')).toBeNull();
        expect(inspector().querySelectorAll('.te-field')).toHaveLength(2);
        expect(inspector().querySelector('input[type="text"]').value).toBe('Hello');
        expect(inspector().querySelector('.te-hint')).toBeNull();
        expect(node.translations.es_ES.text).toBe('Hola');
    });
});
