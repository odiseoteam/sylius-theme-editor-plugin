import { describe, expect, it } from 'vitest';
import { scheme } from '../../assets/admin/theme-editor/fields/scheme.js';

const theme = {
    values: { scheme_dark_background: '#000000' },
    schemes: ['default', 'dark'].map((code) => ({
        code,
        label: code,
        colors: { background: '#ffffff', text: '#111111', primary: '#22b99a' },
        fields: ['background', 'text', 'primary'].map((role) => ({ name: `${code}_${role}`.replace('dark_', 'scheme_dark_'), role })),
    })),
};

function control(values) {
    const editor = { state: { theme }, t: (key) => key };
    const context = {
        editor,
        id: 'f',
        field: { name: 'scheme', label: 'Color scheme', options: { default: 'Shop', dark: 'Dark' } },
        get value() {
            return values.scheme;
        },
        set(value) {
            if (undefined === value) {
                delete values.scheme;
            } else {
                values.scheme = value;
            }
        },
    };

    return scheme(context);
}

const checked = (element) => [...element.querySelectorAll('[aria-checked="true"]')].map((button) => button.dataset.value);

describe('scheme field', () => {
    it('offers none and every scheme, and marks the chosen one', () => {
        const element = control({ scheme: 'dark' });

        expect([...element.querySelectorAll('[role="radio"]')].map((button) => button.dataset.value)).toEqual(['', 'default', 'dark']);
        expect(checked(element)).toEqual(['dark']);
        expect(element.getAttribute('role')).toBe('radiogroup');
    });

    it('picks a scheme, and none takes it away', () => {
        const values = {};
        const element = control(values);

        element.querySelector('[data-value="dark"]').click();
        expect(values).toEqual({ scheme: 'dark' });
        expect(checked(element)).toEqual(['dark']);

        element.querySelector('[data-value=""]').click();
        expect(values).toEqual({});
        expect(checked(element)).toEqual(['']);
    });

    it('moves through the schemes with the arrow keys, none included', () => {
        const values = { scheme: 'dark' };
        const element = control(values);
        document.body.replaceChildren(element);
        const press = (value, key) => element.querySelector(`[data-value="${value}"]`).dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));

        press('dark', 'ArrowRight');
        expect(values).toEqual({});
        expect(document.activeElement.dataset.value).toBe('');

        press('', 'ArrowLeft');
        expect(values).toEqual({ scheme: 'dark' });
        expect(checked(element)).toEqual(['dark']);
        expect([...element.querySelectorAll('[tabindex="0"]')].map((button) => button.dataset.value)).toEqual(['dark']);
    });

    it('shows each scheme with the colors it has now', () => {
        const element = control({});

        expect(element.querySelector('[data-value="dark"] .te-scheme-sample').style.background).toBe('rgb(0, 0, 0)');
    });
});
