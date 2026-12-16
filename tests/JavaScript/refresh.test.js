import { afterEach, describe, expect, it, vi } from 'vitest';
import { readMarkers } from '../../assets/shop/theme-editor/markers.js';
import { refreshPage } from '../../assets/shop/theme-editor/refresh.js';

const page = (text) => `<!--te-hook:page--><p>${text}</p><!--/te-hook:page-->`;

describe('refresh', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        window.history.replaceState(null, '', '/');
    });

    it('leaves the page at the address it was refreshed from, so its own requests carry the new token', async () => {
        document.body.innerHTML = page('old');
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(`<body>${page('new')}</body>`)));

        await refreshPage('/en_US/?_te_preview=new', ['page'], readMarkers(document.body).hooks, () => true);

        expect(document.body.textContent).toBe('new');
        expect(window.location.search).toBe('?_te_preview=new');
    });
});
