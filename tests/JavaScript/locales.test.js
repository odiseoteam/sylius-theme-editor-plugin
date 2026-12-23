import { beforeEach, describe, expect, it } from 'vitest';
import { defaultsOf, editableFields, isDefault, shownValue, valuesOf } from '../../assets/admin/theme-editor/locales.js';

const ENGLISH = { locale: 'en_US', defaultLocale: 'en_US' };
const SPANISH = { locale: 'es_ES', defaultLocale: 'en_US' };
const text = { name: 'text', type: 'text', translatable: true };

describe('locales', () => {
    let node;

    beforeEach(() => {
        node = {
            fields: [
                { name: 'h_layout', type: 'header', translatable: false },
                text,
                { name: 'title', type: 'text', translatable: true },
                { name: 'width', type: 'range', translatable: false },
            ],
            values: { text: 'Hello' },
            translations: {},
            defaults: { title: 'From the shop' },
            bindings: {},
        };
    });

    it('knows the default language', () => {
        expect(isDefault(ENGLISH)).toBe(true);
        expect(isDefault(SPANISH)).toBe(false);
    });

    it('writes each language in its own place', () => {
        valuesOf(node, text, SPANISH).text = 'Hola';
        expect(node.values.text).toBe('Hello');
        expect(node.translations).toEqual({ es_ES: { text: 'Hola' } });

        valuesOf(node, text, ENGLISH).text = 'Hi';
        expect(node.values.text).toBe('Hi');
        expect(node.translations.es_ES.text).toBe('Hola');
    });

    it('edits the version of the default language when it has one', () => {
        // Spanish became the default one after both were written.
        const language = { locale: 'es_ES', defaultLocale: 'es_ES' };
        node.translations = { es_ES: { text: 'Hola' } };

        expect(valuesOf(node, text, language)).toBe(node.translations.es_ES);
        expect(valuesOf(node, { name: 'title' }, language)).toBe(node.values);
    });

    it('hints what the shop shows when a field is empty', () => {
        expect(defaultsOf(node, text, SPANISH)).toEqual({ text: 'Hello', title: 'From the shop' });
        expect(defaultsOf(node, text, ENGLISH)).toEqual({ title: 'From the shop' });

        node.translations = { en_US: { text: 'Hi' } };
        expect(defaultsOf(node, text, ENGLISH).text).toBe('Hello');
    });

    it('shows the text of the language, or the common one, or the one of the shop', () => {
        node.translations = { es_ES: { text: 'Hola' } };

        expect(shownValue(node, 'text', SPANISH)).toBe('Hola');
        expect(shownValue(node, 'text', ENGLISH)).toBe('Hello');
        expect(shownValue(node, 'title', SPANISH)).toBe('From the shop');
        expect(shownValue(node, 'width', SPANISH)).toBeUndefined();
    });

    it('offers in another language only what can be translated', () => {
        expect(editableFields(node, ENGLISH)).toBe(node.fields);
        expect(editableFields(node, SPANISH).map((field) => field.name)).toEqual(['text', 'title']);

        node.bindings.text = 'product.name';
        expect(editableFields(node, SPANISH).map((field) => field.name)).toEqual(['title']);
    });
});
