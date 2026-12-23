import { afterEach, describe, expect, it, vi } from 'vitest';
import { Api, ConflictError, RequestError, SessionExpiredError } from '../../assets/admin/theme-editor/api.js';

const json = (body, status = 200) => ({ ok: status < 400, status, redirected: false, headers: new Headers({ 'Content-Type': 'application/json' }), json: async () => body });
const config = { csrf: 'old', state: '/state', draft: '/draft', publish: '/publish', discard: '/discard', links: '/links', media: '/media' };

describe('api', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('a redirect to the login page is a SessionExpiredError', async () => {
        // A PUT keeps its method through the redirect, and the login page refuses it.
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 405, redirected: true, headers: new Headers({ 'Content-Type': 'text/html' }) }));

        await expect(new Api(config).saveDraft({})).rejects.toBeInstanceOf(SessionExpiredError);
    });

    it('an error keeps its status', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(json({}, 500)));

        await expect(new Api(config).publish()).rejects.toMatchObject({ status: 500 });
        await expect(new Api(config).publish()).rejects.toBeInstanceOf(RequestError);
    });

    it('a 409 is a conflict that carries the current revisions', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(json({ revisions: { '@theme': 'theirs' } }, 409)));

        const error = await new Api(config).saveDraft({}).catch((reason) => reason);

        expect(error).toBeInstanceOf(ConflictError);
        expect(error.revisions).toEqual({ '@theme': 'theirs' });
    });

    it('a rejected token is renewed once and the request repeated', async () => {
        // It happens after signing in again in another tab.
        const fetch = vi.fn()
            .mockResolvedValueOnce(json({}, 403))
            .mockResolvedValueOnce(json({ csrf: 'new' }))
            .mockResolvedValueOnce(json({ hasDraft: true }));
        vi.stubGlobal('fetch', fetch);

        expect(await new Api(config).saveDraft({ a: 1 })).toEqual({ hasDraft: true });
        expect(fetch.mock.calls[2][1].headers['X-CSRF-Token']).toBe('new');
        expect(fetch.mock.calls[2][1].body).toBe('{"a":1}');
    });

    it('tells the resource and the language on screen, when there are', async () => {
        const fetch = vi.fn().mockResolvedValue(json({}));
        vi.stubGlobal('fetch', fetch);
        const api = new Api(config);

        await api.state({ resource: 'tee', locale: 'es_ES' });
        await api.saveDraft({}, { resource: null, locale: 'es_ES' });
        await api.state({ resource: null, locale: null });

        expect(fetch.mock.calls.map(([url]) => url)).toEqual(['/state?resource=tee&locale=es_ES', '/draft?locale=es_ES', '/state']);
    });

    it('publishing tells what is on screen', async () => {
        const fetch = vi.fn().mockResolvedValue(json({ hasDraft: false }));
        vi.stubGlobal('fetch', fetch);

        await new Api(config).publish({ '@theme': 't1' });

        expect(fetch.mock.calls[0][1].body).toBe('{"revisions":{"@theme":"t1"}}');
    });

    it('its requests are never where signing in returns to', async () => {
        const fetch = vi.fn().mockResolvedValue(json({}));
        vi.stubGlobal('fetch', fetch);

        await new Api(config).state();

        expect(fetch.mock.calls[0][1].headers['X-Requested-With']).toBe('XMLHttpRequest');
    });
});
