import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { openDialog } from '../../assets/admin/theme-editor/dialog.js';
import { find } from '../../assets/admin/theme-editor/tree.js';
import { openVersions } from '../../assets/admin/theme-editor/versions.js';
import { createEditor } from './editor.js';

const versions = [
    { id: 3, publishedAt: '2026-12-23T10:42:00+00:00', author: 'Jane Doe', changes: ['Home page', 'Theme settings'], restoreUrl: '/restore/3' },
    { id: 2, publishedAt: '2026-12-22T18:15:00+00:00', author: null, changes: ['Header'], restoreUrl: '/restore/2' },
    { id: 1, publishedAt: null, author: null, changes: [], restoreUrl: '/restore/1' },
];

describe('version history', () => {
    let current;
    const open = async (answers = {}) => {
        current = createEditor({ answers: { versions: { versions }, restore: { hasDraft: true }, ...answers } });
        await current.editor.load();
        await openVersions(current.editor);

        return current;
    };
    const rows = () => [...document.querySelectorAll('.te-version')];
    const button = (index) => rows()[index].querySelector('button');
    const dialog = () => document.querySelector('.te-dialog');
    const status = () => document.querySelector('[data-te-status]').textContent;
    const click = async (index) => {
        button(index).click();
        await vi.waitFor(() => expect(current.editor.root.inert).toBeFalsy());
        await new Promise((resolve) => { setTimeout(resolve); });
    };

    beforeEach(() => {
        sessionStorage.clear();
        document.documentElement.lang = 'en';
    });

    afterEach(() => {
        current?.editor.disconnect();
        vi.unstubAllGlobals();
    });

    it('says when each one was published, by whom and what changed', async () => {
        await open();

        expect(rows()).toHaveLength(3);
        expect(rows()[0].textContent).toContain('Dec 23, 2026');
        expect(rows()[0].textContent).toContain('Jane Doe · Home page, Theme settings');
        expect(rows()[1].textContent).toContain('Header');
        expect(rows()[1].textContent).not.toContain('·');
        expect(rows()[2].textContent).toContain('version_first');
    });

    it('offers to restore every one but the current', async () => {
        await open();

        expect(rows()[0].textContent).toContain('version_current');
        expect(button(0)).toBeNull();
        expect(button(1).textContent).toBe('version_restore');
        expect(button(2).textContent).toBe('version_restore');
    });

    it('says so when nothing was published', async () => {
        await open({ versions: { versions: [] } });

        expect(rows()).toHaveLength(0);
        expect(dialog().textContent).toContain('versions_empty');
    });

    it('restores one as a draft and loads it', async () => {
        const { requests } = await open();
        await click(1);

        expect(requests.slice(-2).map(({ method, url, body }) => [method, url.split('?')[0], body])).toEqual([
            ['POST', '/restore/2', { replaceDraft: false }],
            ['GET', '/state', null],
        ]);
        expect(dialog()).toBeNull();
        expect(status()).toBe('version_restored');
    });

    it('says so when the shop already shows it', async () => {
        await open({ restore: { hasDraft: false } });
        await click(1);

        expect(status()).toBe('version_same');
    });

    it('asks before replacing unpublished changes', async () => {
        const { requests } = await open({ restore: ({ replaceDraft }) => (replaceDraft ? { hasDraft: true } : 409) });
        await click(1);

        expect(document.querySelectorAll('.te-dialog')).toHaveLength(1);
        expect(button(1).textContent).toBe('version_replace');
        expect(requests.at(-1).url).toBe('/restore/2');

        await click(1);

        expect(requests.at(-2).body).toEqual({ replaceDraft: true });
        expect(dialog()).toBeNull();
        expect(status()).toBe('version_restored');
    });

    it('does not take the second click of a double click as the confirmation', async () => {
        const { requests } = await open({ restore: 409 });
        await click(1);
        button(1).dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 2 }));
        await new Promise((resolve) => { setTimeout(resolve); });

        expect(requests.filter(({ url }) => url === '/restore/2')).toHaveLength(1);
        expect(button(1).textContent).toBe('version_replace');
    });

    it('leaves the confirmation ready for the keyboard', async () => {
        await open({ restore: 409 });
        await click(1);

        expect(document.activeElement).toBe(button(1));
    });

    it('is usable after two clicks while a change was being saved', async () => {
        const { editor, requests } = await open({ restore: 409 });
        find(editor.state, 'page|hero1|heading1').node.values.text = 'Changed';
        editor.commit(['page']);
        button(1).click();
        button(1).click();
        await vi.waitFor(() => expect(requests.filter(({ url }) => url === '/restore/2')).toHaveLength(2));
        await new Promise((resolve) => { setTimeout(resolve, 10); });

        expect(editor.root.inert).toBeFalsy();
    });

    it('says to reload when it was restored but could not be loaded', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const { editor } = await open({ restore: () => {
            vi.spyOn(editor.api, 'state').mockRejectedValue(new Error('down'));

            return { hasDraft: true };
        } });
        await click(1);

        expect(status()).toBe('version_reload');
        expect(document.querySelector('[data-te-badge]').textContent).toBe('unpublished');
    });

    it('opens once, and not over a question that is waiting for an answer', async () => {
        const { editor } = await open();
        await openVersions(editor);
        expect(document.querySelectorAll('.te-dialog')).toHaveLength(1);

        document.querySelector('.te-backdrop').remove();
        const opening = openVersions(editor);
        expect(status()).toBe('loading');
        openDialog(editor, 'Conflict', [], { dismissible: false });
        await opening;
        expect(document.querySelectorAll('.te-dialog')).toHaveLength(1);
        expect(rows()).toHaveLength(0);
    });

    it('saves what is pending first, so it counts as an unpublished change', async () => {
        const { editor, requests } = await open();
        find(editor.state, 'page|hero1|heading1').node.values.text = 'Changed';
        editor.commit(['page']);
        await click(1);

        expect(requests.slice(2).map(({ method, url }) => `${method} ${url.split('?')[0]}`)).toEqual(['PUT /draft', 'POST /restore/2', 'GET /state']);
    });

    it('restores nothing when what is pending cannot be saved', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const { editor, requests } = await open({ draft: 500 });
        find(editor.state, 'page|hero1|heading1').node.values.text = 'Changed';
        editor.commit(['page']);
        await click(1);

        expect(requests.some(({ url }) => url.startsWith('/restore'))).toBe(false);
        expect(dialog()).toBeNull();
        expect(status()).toBe('save_failed');
        expect(find(editor.state, 'page|hero1|heading1').node.values.text).toBe('Changed');
    });

    it('says so when it could not be restored', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await open({ restore: 500 });
        await click(1);

        expect(dialog()).toBeNull();
        expect(status()).toBe('version_failed');
    });

    it('opens nothing when the list cannot be read', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await open({ versions: 500 });

        expect(dialog()).toBeNull();
        expect(status()).toBe('versions_failed');
    });

    it.each(['es_ES', 'not a language', ''])('writes the date with the page in "%s"', async (lang) => {
        document.documentElement.lang = lang;
        await open();

        expect(rows()[0].textContent).toContain('2026');
    });

    it('knows a language with a script and a region', async () => {
        document.documentElement.lang = 'zh_Hans_CN';
        await open();

        expect(rows()[0].textContent).toContain('2026年12月23日');
    });
});
