import { vi } from 'vitest';
import { Editor } from '../../assets/admin/theme-editor/editor.js';
import { createState } from './state.js';

const PARTS = ['sidebar', 'inspector', 'layer', 'frame-wrap', 'status', 'badge', 'page-label', 'page-icon', 'locale-label', 'notice'];
const BUTTONS = ['save', 'undo', 'redo', 'more', 'inspect', 'page-btn'];

const json = (body, status = 200) => ({ ok: status < 400, status, redirected: false, headers: new Headers({ 'Content-Type': 'application/json' }), json: async () => body });

/**
 * An editor over a server that answers states.
 *
 * @param answers what each language answers: a state, or the status of an error. Also "draft", "versions",
 *                "restore", "revisions", "publish" and "undo-assistant"; a function gets the body of the request
 */
export function createEditor({ locales = ['en_US', 'es_ES'], answers = {} } = {}) {
    vi.stubGlobal('ResizeObserver', class { observe() {} disconnect() {} });
    document.body.innerHTML = `<div id="root">
        ${PARTS.map((name) => `<div data-te-${name}></div>`).join('')}
        ${BUTTONS.map((name) => `<button data-te-${name}></button>`).join('')}
        <button data-te-locale-btn hidden></button>
        <iframe data-te-frame></iframe>
    </div>`;
    const requests = [];
    vi.stubGlobal('fetch', vi.fn(async (url, { method, body }) => {
        const locale = new URL(url, 'http://localhost').searchParams.get('locale');
        requests.push({ method, url, locale, body: body ? JSON.parse(body) : null });
        const name = 'PUT' === method ? 'draft' : /^\/(versions|restore|revisions|publish|undo-assistant)/.exec(url)?.[1];
        const configured = answers[name ?? locale] ?? {};
        const answer = 'function' === typeof configured ? configured(JSON.parse(body ?? null)) : configured;
        if ('number' === typeof answer) {
            return json({}, answer);
        }

        if (name && 'draft' !== name) {
            return json(answer);
        }

        return 'PUT' === method
            ? json({ hasDraft: true, revisions: {}, preview: { previewUrl: `about:blank#${locale}` } })
            : json({ ...createState(), hasDraft: false, revisions: {}, previewUrl: `about:blank#${locale}`, ...answer });
    }));
    const names = { en_US: 'English', es_ES: 'Spanish' };
    const editor = new Editor(document.getElementById('root'), {
        csrf: 'token', page: 'home', channel: 'WEB', channels: [], state: '/state', draft: '/draft', links: '/links', versions: '/versions', revisions: '/revisions', publish: '/publish', undo_assistant: '/undo-assistant',
        pages: [{ code: 'home', label: 'Home', icon: 'tabler:home', url: '/home' }],
        locales: locales.map((code) => ({ code, name: names[code] })),
        defaultLocale: locales[0] ?? null,
        translations: { empty_same_as_language: 'Same as in {language}', language_note: 'Writing in {language}', nothing_in_language: 'Nothing in {language}' },
    });

    return { editor, requests, element: (name) => document.querySelector(`[data-te-${name}]`) };
}
