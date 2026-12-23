import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { openDialog } from '../../assets/admin/theme-editor/dialog.js';
import { find } from '../../assets/admin/theme-editor/tree.js';
import { createEditor } from './editor.js';

const assistant = { changedAt: '2026-12-23T10:00:00+00:00', editedSince: false };

describe('changes of an assistant', () => {
    let current;
    const open = async (answers = {}) => {
        current = createEditor({ answers });
        await current.editor.load();

        return current;
    };
    const notice = () => document.querySelector('[data-te-notice]');
    const button = () => notice().querySelector('button');
    const status = () => document.querySelector('[data-te-status]').textContent;
    const settle = async () => {
        await vi.waitFor(() => expect(current.editor.root.inert).toBeFalsy());
        await new Promise((resolve) => { setTimeout(resolve); });
    };
    const sent = () => current.requests.map(({ method, url }) => `${method} ${url.split('?')[0]}`);
    const edit = () => {
        find(current.editor.state, 'page|hero1|heading1').node.values.text = 'Changed';
        current.editor.commit(['page']);
    };

    beforeEach(() => sessionStorage.clear());
    afterEach(() => {
        current?.editor.disconnect();
        vi.unstubAllGlobals();
    });

    it('are told while they can be undone', async () => {
        await open();
        expect(notice().hidden).toBe(true);
        current.editor.disconnect();

        await open({ en_US: { hasDraft: true, assistant } });
        expect(notice().hidden).toBe(false);
        expect(notice().textContent).toContain('assistant_changed');
        expect(button().textContent).toBe('assistant_undo');
    });

    it('are undone with one click, and the draft there was is loaded', async () => {
        let undone = false;
        await open({
            en_US: () => ({ hasDraft: true, assistant: undone ? null : assistant }),
            'undo-assistant': () => { undone = true; return { hasDraft: true }; },
        });
        button().click();
        await settle();

        expect(sent().slice(-2)).toEqual(['POST /undo-assistant', 'GET /state']);
        expect(notice().hidden).toBe(true);
        expect(status()).toBe('assistant_undone');
    });

    it('ask first when somebody edited after them', async () => {
        await open({ en_US: { hasDraft: true, assistant: { ...assistant, editedSince: true } }, 'undo-assistant': { hasDraft: false } });
        button().click();
        await settle();
        expect(button().textContent).toBe('assistant_undo_confirm');
        button().dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 2 }));
        await settle();
        expect(sent()).not.toContain('POST /undo-assistant');

        button().click();
        await settle();
        expect(sent()).toContain('POST /undo-assistant');
    });

    it('ask first when there is something not saved yet, and save it before', async () => {
        await open({ en_US: { hasDraft: true, assistant }, 'undo-assistant': { hasDraft: false } });
        edit();
        button().click();
        expect(button().textContent).toBe('assistant_undo_confirm');
        button().click();
        await settle();

        expect(sent().slice(-3)).toEqual(['PUT /draft', 'POST /undo-assistant', 'GET /state']);
    });

    it('know about the edits that were saved after them', async () => {
        await open({ en_US: { hasDraft: true, assistant } });
        vi.spyOn(current.editor.api, 'saveDraft').mockResolvedValue({ hasDraft: true, revisions: {}, assistant: { ...assistant, editedSince: true } });
        edit();
        await current.editor.saver.flush();
        button().click();

        expect(button().textContent).toBe('assistant_undo_confirm');
    });

    it('say when they could not be undone', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await open({ en_US: { hasDraft: true, assistant }, 'undo-assistant': 500 });
        button().click();
        await settle();

        expect(status()).toBe('assistant_undo_failed');
        expect(notice().hidden).toBe(false);
    });

    it('are not told anymore once they are published', async () => {
        await open({ en_US: { hasDraft: true, assistant }, publish: { hasDraft: false } });
        await current.editor.publish();

        expect(notice().hidden).toBe(true);
    });

    describe('with the editor open', () => {
        const check = async () => {
            window.dispatchEvent(new Event('focus'));
            await settle();
        };

        it('are loaded, with the same thing selected', async () => {
            const changed = { page: 'new' };
            const { editor } = await open({ revisions: { hasDraft: true, revisions: changed, assistant }, en_US: { revisions: { page: 'old' } } });
            editor.select('page|hero1|heading1');
            await check();

            expect(sent().slice(-2)).toEqual(['GET /revisions', 'GET /state']);
            expect(editor.ui.selected).toBe('page|hero1|heading1');
            expect(status()).toBe('draft_updated');
        });

        it('load nothing when the page is the same, but tell what is new of the draft', async () => {
            await open({ revisions: { hasDraft: true, revisions: { page: 'same', header: '' }, assistant }, en_US: { revisions: { page: 'same' } } });
            await check();

            expect(sent().slice(-1)).toEqual(['GET /revisions']);
            expect(notice().hidden).toBe(false);
            expect(document.querySelector('[data-te-badge]').textContent).toBe('unpublished');
        });

        it('wait for what is not saved, for a question and for who is writing', async () => {
            const { editor } = await open({ revisions: { hasDraft: true, revisions: { page: 'new' }, assistant } });
            const asked = () => sent().filter((request) => 'GET /revisions' === request).length;

            vi.spyOn(editor.saver, 'flush').mockResolvedValue(false);
            edit();
            await check();
            expect(asked()).toBe(0);
            await editor.saver.reset();

            const close = openDialog(editor, 'Question', []);
            await check();
            expect(asked()).toBe(0);
            close();

            editor.els.more.click();
            await check();
            expect(asked()).toBe(0);
            editor.popover.close();

            editor.els.sidebar.firstElementChild.classList.add('is-dragging');
            await check();
            expect(asked()).toBe(0);
            editor.els.sidebar.firstElementChild.classList.remove('is-dragging');

            const input = document.createElement('input');
            editor.els.inspector.append(input);
            vi.spyOn(document, 'hasFocus').mockReturnValue(true);
            input.focus();
            await check();
            expect(asked()).toBe(0);

            input.blur();
            await check();
            expect(asked()).toBe(1);
        });

        it('do not hide a save that is on its way', async () => {
            const { editor } = await open({ revisions: { hasDraft: true, revisions: { page: 'new' }, assistant } });
            let finish;
            vi.spyOn(editor.api, 'saveDraft').mockReturnValue(new Promise((resolve) => { finish = resolve; }));
            edit();
            const saving = editor.saver.flush();
            await vi.waitFor(() => expect(editor.api.saveDraft).toHaveBeenCalled());
            await check();
            expect(sent()).not.toContain('GET /revisions');

            finish({ hasDraft: true, revisions: {}, assistant: null });
            await saving;
        });
    });
});
