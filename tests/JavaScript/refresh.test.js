import { afterEach, describe, expect, it, vi } from 'vitest';
import { readMarkers } from '../../assets/shop/theme-editor/markers.js';
import { PageRefresher, refreshPage } from '../../assets/shop/theme-editor/refresh.js';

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

    it('what a newer refresh left behind is refreshed with it', async () => {
        const both = (text) => `<!--te-hook:header--><p>${text} header</p><!--/te-hook:header--><!--te-hook:footer--><p>${text} footer</p><!--/te-hook:footer-->`;
        document.body.innerHTML = both('old');
        const answers = [];
        vi.stubGlobal('fetch', vi.fn(() => new Promise((resolve) => { answers.push(() => resolve(new Response(`<body>${both('new')}</body>`))); })));
        const refresher = new PageRefresher();
        const { hooks } = readMarkers(document.body);

        const first = refresher.refresh('/en_US/', ['header'], hooks);
        const second = refresher.refresh('/en_US/', ['footer'], hooks);
        answers.forEach((answer) => answer());

        expect(await first).toBe(false);
        expect(await second).toBe(true);
        expect(document.body.textContent).toBe('new headernew footer');
    });

    it('what was already refreshed is not swapped again', async () => {
        document.body.innerHTML = page('old');
        vi.stubGlobal('fetch', vi.fn(async () => new Response(`<body>${page('new')}</body>`)));
        const refresher = new PageRefresher();
        await refresher.refresh('/en_US/', ['page'], readMarkers(document.body).hooks);
        const shown = document.querySelector('p');

        await refresher.refresh('/en_US/', [], readMarkers(document.body).hooks);

        expect(document.querySelector('p')).toBe(shown);
    });
});
