import { describe, expect, it } from 'vitest';
import { schemeColors } from '../../assets/admin/theme-editor/theme.js';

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
