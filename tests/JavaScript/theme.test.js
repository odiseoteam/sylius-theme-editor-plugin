import { describe, expect, it } from 'vitest';
import { applyPreset, isApplied, schemeColors } from '../../assets/admin/theme-editor/theme.js';

const dark = {
    code: 'dark',
    colors: { background: '#18212f', text: '#f8fafc', primary: '#5eead4' },
    fields: [
        { name: 'scheme_dark_background', role: 'background' },
        { name: 'scheme_dark_text', role: 'text' },
        { name: 'scheme_dark_primary', role: 'primary' },
    ],
};

describe('schemeColors', () => {
    it('takes what the merchant chose over the original colors', () => {
        const theme = { values: { scheme_dark_text: '#eeeeee' }, schemes: [dark] };

        expect(schemeColors(theme, 'dark')).toEqual({ background: '#18212f', text: '#eeeeee', primary: '#5eead4' });
    });

    it('knows no scheme that is not there', () => {
        expect(schemeColors({ values: {}, schemes: [dark] }, 'gone')).toBeNull();
    });
});

describe('styles', () => {
    const theme = (values) => ({
        values,
        schemes: [{ code: 'default', colors: {}, fields: [{ name: 'background', role: 'background' }, { name: 'text', role: 'text' }, { name: 'primary', role: 'primary' }] }],
        groups: [
            { code: 'brand', styled: false, fields: [{ name: 'logo' }] },
            { code: 'buttons', styled: true, fields: [{ name: 'radius' }] },
            { code: 'layout', styled: true, fields: [{ name: 'page_width' }] },
        ],
    });
    const night = { code: 'night', values: { primary: '#222222', radius: 4 } };
    const original = { code: 'original', values: {} };

    it('sets what the style says and takes away the rest, but never the logo', () => {
        const current = theme({ logo: 'a.svg', primary: '#111111', text: '#333333', radius: 8, page_width: 1400, kept_by_a_plugin: 1 });

        applyPreset(current, night);

        expect(current.values).toEqual({ logo: 'a.svg', primary: '#222222', radius: 4, kept_by_a_plugin: 1 });
    });

    it('the original look leaves only what no style touches', () => {
        const current = theme({ logo: 'a.svg', primary: '#111111', radius: 8 });

        applyPreset(current, original);

        expect(current.values).toEqual({ logo: 'a.svg' });
    });

    it('knows the style that is applied until something changes', () => {
        const current = theme({ logo: 'a.svg' });
        applyPreset(current, night);

        expect(isApplied(current, night)).toBe(true);
        expect(isApplied(current, original)).toBe(false);

        current.values.primary = '#000000';
        expect(isApplied(current, night)).toBe(false);
    });
});
