import { Api, ConflictError, SessionExpiredError } from './api.js';
import { renderAssistantNotice } from './assistant-notice.js';
import { openDialog } from './dialog.js';
import { h, storage } from './dom.js';
import { DraftSaver } from './draft-saver.js';
import { History } from './history.js';
import { Inspector } from './inspector.js';
import { isDefault, rememberLocale } from './locales.js';
import { menuItem, picker } from './picker.js';
import { Popover } from './popover.js';
import { PreviewFrame } from './preview-frame.js';
import { openShortcuts, runShortcut } from './shortcuts.js';
import { rememberResource, Sidebar } from './sidebar.js';
import { applyPreset } from './theme.js';
import { createBlock, createSection, displayName, find, isCore, pasteTarget, recreate, sectionKeyOf, transferNode, walk } from './tree.js';
import { openVersions } from './versions.js';
import { DraftWatcher } from './watcher.js';
import { ZoneTracker } from './zones.js';

const CLIPBOARD_KEY = 'odiseo-theme-editor:clipboard';
const NAME_LENGTH = 64;
/** How long after a key somebody is still writing. */
const WRITING_MS = 5000;
const TYPING = 'input, textarea, select, [contenteditable="true"]';

/**
 * The editor screen: the tree on the left, the shop in the middle, the settings on the right. It owns
 * the state; the columns draw it and call back here to change it.
 */
export class Editor {
    #scrollAfterRefresh = null;
    #locks = 0;
    #loads = 0;
    #wroteAt = 0;

    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.state = null;
        this.history = null;
        this.ui = { tab: 'sections', selected: null, expanded: new Set(), openTheme: new Set(), inspecting: true, resource: rememberResource(config), locale: rememberLocale(config) };
        // Aborted on disconnect: it removes every listener set outside the editor's own elements.
        this.lifetime = new AbortController();

        // Texts come translated from the server; an unknown key shows as written.
        this.t = (key) => config.translations[key] ?? key;
        this.icon = (name) => root.querySelector(`template[data-te-icon="${name}"]`)?.innerHTML ?? '';
        this.els = Object.fromEntries(['sidebar', 'inspector', 'layer', 'frame', 'frame-wrap', 'status', 'badge', 'save', 'undo', 'redo', 'more', 'inspect', 'page-btn', 'page-label', 'page-icon', 'locale-btn', 'locale-label', 'notice']
            .map((name) => [name.replace(/-(\w)/g, (match, letter) => letter.toUpperCase()), root.querySelector(`[data-te-${name}]`)]));

        this.api = new Api(config);
        this.popover = new Popover(this.els.layer);
        this.preview = new PreviewFrame({
            frame: this.els.frame,
            wrap: this.els.frameWrap,
            onMessage: (message) => this.#receive(message),
            onScale: () => this.#syncPreview(),
            onSilence: () => this.setStatus(this.t('preview_not_connected')),
            signal: this.lifetime.signal,
        });
        this.saver = new DraftSaver({
            send: () => this.#save(),
            onStatus: (status) => this.setStatus(this.t(status)),
            onSaved: (answer, hooks) => {
                Object.assign(this.state, { hasDraft: answer.hasDraft, assistant: answer.assistant ?? null }, answer.preview);
                this.#renderChrome();
                if (!this.saver.dirty) {
                    this.setStatus('');
                }
                this.preview.refresh(hooks, this.state.previewUrl);
            },
            onError: (error) => this.#reportSave(error),
        });
        this.watcher = new DraftWatcher({
            ask: () => this.api.revisions(),
            moment: () => this.#moment(),
            onAnswer: (answer) => this.#follow(answer),
            onSessionExpired: (error) => this.report(error),
            onSessionBack: () => this.setStatus(''),
            signal: this.lifetime.signal,
        });
        this.sidebar = new Sidebar(this);
        this.inspector = new Inspector(this);
        this.els.pageLabel.textContent = this.page.label;
        this.els.pageIcon.innerHTML = this.icon(this.page.icon);
        this.els.localeBtn.hidden = config.locales.length < 2;
        this.#renderLocale();
        this.#listen();
    }

    get page() {
        return this.config.pages.find((page) => page.code === this.config.page);
    }

    /** The language the texts are read and written in. */
    get language() {
        return { locale: this.ui.locale, defaultLocale: this.config.defaultLocale };
    }

    /** What the state and the preview are asked for. */
    get view() {
        return { resource: this.ui.resource, locale: this.ui.locale };
    }

    localeName(code) {
        return this.config.locales.find((locale) => locale.code === code)?.name ?? code;
    }

    nodeIcon(node) {
        return this.icon(node.icon ?? ('block' === node.kind ? 'tabler:square' : 'tabler:section'));
    }

    setStatus(...content) {
        this.els.status.replaceChildren(...content);
    }

    /** Tells the merchant what went wrong. Nothing is lost: unsaved changes stay on screen and are retried. */
    report(error, message = 'load_failed') {
        console.error(error);
        if (error instanceof SessionExpiredError) {
            this.setStatus(this.t('session_expired'), ' ', h('a', { href: this.config.login, target: '_blank', rel: 'noopener' }, this.t('session_login')));
        } else {
            this.setStatus(this.t(message));
        }
    }

    // --- loading and publishing --------------------------------------------------------------

    /** Nothing can be changed while the whole state is about to be replaced: the change would be lost. */
    async #locked(task) {
        this.#locks += 1;
        this.root.inert = true;
        try {
            return await task();
        } finally {
            this.#locks -= 1;
            this.root.inert = this.#locks > 0;
        }
    }

    /** False when it could not. */
    load() {
        return this.#locked(async () => {
            let error = await this.#load();
            if (404 === error?.status && !isDefault(this.language)) {
                const { locale } = this.ui;
                this.ui.locale = this.config.defaultLocale;
                this.#renderLocale();
                error = await this.#load();
                if (!error) {
                    this.#nothingIn(locale);
                }
            }

            return !error;
        });
    }

    /** The error, when there is one. */
    async #load() {
        this.setStatus(this.t('loading'));
        let state;
        try {
            state = await this.api.state(this.view);
        } catch (error) {
            this.report(error, 404 === error.status ? 'nothing_to_preview' : 'load_failed');
            this.sidebar.render();

            return error;
        }
        this.state = state;
        this.#loads += 1;
        // Another one when the channel lost that language while the editor was open.
        this.ui.locale = state.locale ?? this.ui.locale;
        this.#renderLocale();
        this.#forgetLostSelection();
        this.history = new History(this.#snapshot());
        this.tracker = new ZoneTracker(state);
        this.render();
        this.setStatus('');
        this.preview.load(state.previewUrl);

        return null;
    }

    async #save() {
        const { tracker } = this;
        const changes = tracker.changes();
        if (!changes) {
            return { hasDraft: this.state.hasDraft, assistant: this.state.assistant };
        }
        const answer = await this.api.saveDraft(changes, this.view);
        tracker.saved(changes, answer.revisions);

        return answer;
    }

    #reportSave(error) {
        if (error instanceof ConflictError) {
            this.#resolveConflict(error);
        } else {
            this.report(error, 'save_failed');
        }
    }

    /**
     * Someone else changed the same part: the merchant decides which version stays.
     *
     * @param afterMine what was being done, once the merchant's version is saved
     */
    #resolveConflict({ revisions }, afterMine = null) {
        this.saver.pause();
        this.setStatus(this.t('conflict_title'));
        const choice = (label, className, action) => h('button', {
            type: 'button',
            class: `btn ${className}`,
            onclick: () => {
                close();
                action();
            },
        }, this.t(label));

        const close = openDialog(this, this.t('conflict_title'), [
            h('p', { class: 'te-dialog-text' }, this.t('conflict_text')),
            h('div', { class: 'te-dialog-foot' },
                choice('conflict_theirs', '', () => this.#locked(async () => {
                    await this.saver.reset();
                    this.saver.resume();
                    await this.load();
                })),
                choice('conflict_mine', 'btn-primary', async () => {
                    this.tracker.rebase(revisions);
                    this.saver.change();
                    if (await this.saver.resume()) {
                        await afterMine?.();
                    }
                }),
            ),
        ], { dismissible: false });
    }

    async publish() {
        if (!this.state || (!this.state.hasDraft && !this.saver.dirty)) {
            return;
        }
        try {
            await this.saver.flush(async () => {
                this.setStatus(this.t('publishing'));
                this.state.hasDraft = (await this.api.publish(this.tracker.revisions)).hasDraft;
                this.state.assistant = null;
                // An answer from before is about another draft.
                this.#loads += 1;
                this.#renderChrome();
                this.setStatus(this.t('saved_published'));
            });
        } catch (error) {
            if (error instanceof ConflictError) {
                this.#resolveConflict(error, () => this.publish());
            } else {
                this.report(error, 'publish_failed');
            }
        }
    }

    discard() {
        return this.#locked(async () => {
            await this.saver.reset();
            try {
                await this.api.discard();
            } catch (error) {
                this.report(error, 'save_failed');

                return;
            }
            await this.load();
        });
    }

    /** What is on screen, for the watcher; null while it is not the moment to replace it. */
    #moment() {
        const { saver, state, root } = this;
        const isBusy = !state || root.inert || saver.dirty || saver.sending || Date.now() - this.#wroteAt < WRITING_MS || this.popover.isOpen || null !== root.querySelector('.te-backdrop, .is-dragging');

        return isBusy ? null : `${this.#loads}:${saver.sent}`;
    }

    /** Loads the draft when it is not the one on screen anymore. */
    async #follow({ hasDraft, revisions, assistant }) {
        const mine = this.tracker.revisions;
        if (Object.entries(revisions).some(([zone, revision]) => (mine[zone] ?? '') !== revision)) {
            if (await this.load()) {
                this.setStatus(this.t('draft_updated'));
            }

            return;
        }
        // The draft is one for every page: the change may be in another.
        Object.assign(this.state, { hasDraft, assistant });
        this.#renderChrome();
    }

    undoAssistant() {
        return this.#locked(async () => {
            if (!await this.saver.flush()) {
                return;
            }
            try {
                await this.api.undoAssistant(this.state.assistant?.revision ?? '');
            } catch (error) {
                await this.#undoRefused(error);

                return;
            }
            if (await this.load()) {
                this.setStatus(this.t('assistant_undone'));
            }
        });
    }

    /** Somebody changed the draft since: they have to see it before deciding. */
    async #undoRefused(error) {
        if (error instanceof ConflictError) {
            try {
                await this.#follow(await this.api.revisions());
                this.setStatus(this.t('draft_updated'));

                return;
            } catch (failure) {
                this.report(failure, 'assistant_undo_failed');

                return;
            }
        }
        this.report(error, 'assistant_undo_failed');
    }

    /** Null when they could not be read. */
    async versions() {
        try {
            return await this.api.versions();
        } catch (error) {
            this.report(error, 'versions_failed');

            return null;
        }
    }

    /**
     * Brings a published version back as the draft.
     *
     * @return false when there are unpublished changes, and replacing them has to be confirmed
     */
    restore(version, replaceDraft = false) {
        return this.#locked(async () => {
            // What is not saved yet counts as unpublished changes too: the server has to know about it.
            if (!await this.saver.flush()) {
                return true;
            }
            let hasDraft;
            try {
                ({ hasDraft } = await this.api.restore(version.restoreUrl, replaceDraft));
            } catch (error) {
                if (error instanceof ConflictError) {
                    return false;
                }
                this.report(error, 'version_failed');

                return true;
            }
            if (await this.load()) {
                this.setStatus(this.t(hasDraft ? 'version_restored' : 'version_same'));
            } else if (hasDraft) {
                this.state.hasDraft = true;
                this.#renderChrome();
                this.setStatus(this.t('version_reload'));
            }

            return true;
        });
    }

    async previewWith(resource) {
        this.popover.close();
        if (!await this.saver.flush()) {
            return;
        }
        this.ui.resource = resource;
        rememberResource(this.config, resource);
        await this.load();
    }

    /** Writes and previews in another language. It stays in the current one when a change could not be saved, or there is nothing to show. */
    async switchLocale(code) {
        const previous = this.ui.locale;
        if (code === previous || !await this.saver.flush()) {
            return;
        }
        await this.#locked(async () => {
            this.ui.locale = code;
            const error = await this.#load();
            if (!error) {
                rememberLocale(this.config, this.ui.locale);

                return;
            }
            this.ui.locale = previous;
            // The tree was drawn in the other one.
            this.sidebar.render();
            if (404 === error.status) {
                this.#nothingIn(code);
            }
        });
    }

    #nothingIn(locale) {
        this.setStatus(this.t('nothing_in_language').replace('{language}', this.localeName(locale)));
    }

    #renderLocale() {
        this.els.localeLabel.textContent = this.localeName(this.ui.locale);
    }

    /** Opens another page or channel. False when a change could not be saved. */
    async leaveTo(url) {
        const saved = await this.saver.flush();
        if (saved) {
            window.location.href = url;
        }

        return saved;
    }

    disconnect() {
        this.lifetime.abort();
        this.popover.close();
    }

    // --- changes -----------------------------------------------------------------------------

    /** Every change goes through here: history, columns and the draft. */
    commit(hooks, { tag = null, sidebar = true, inspector = true } = {}) {
        this.history.push(this.#snapshot(), tag);
        this.render({ sidebar, inspector });
        this.saver.change(hooks);
    }

    undo() {
        this.#restore(this.history.undo());
    }

    redo() {
        this.#restore(this.history.redo());
    }

    #restore(snapshot) {
        if (null === snapshot) {
            return;
        }
        const { groups, theme } = JSON.parse(snapshot);
        this.state.groups = groups;
        this.state.theme.values = theme;
        this.#forgetLostSelection();
        this.render();
        this.saver.change(groups.map((group) => group.hook));
    }

    #snapshot() {
        return JSON.stringify({ groups: this.state.groups, theme: this.state.theme.values });
    }

    #forgetLostSelection() {
        if (this.ui.selected && !find(this.state, this.ui.selected)) {
            this.ui.selected = null;
        }
    }

    select(key, { fromPreview = false } = {}) {
        const entry = key ? find(this.state, key) : null;
        this.ui.selected = entry ? key : null;
        this.inspector.renaming = false;
        if (entry) {
            this.ui.tab = 'sections';
            entry.parents.forEach((parent) => this.ui.expanded.add(parent.key));
        }
        this.render();
        if (fromPreview) {
            this.sidebar.showSelected();
        } else {
            this.preview.post({ type: 'te:select', key: this.ui.selected, scroll: true });
        }
    }

    selectSibling(delta) {
        const key = this.sidebar.siblingOf(this.ui.selected, delta);
        if (key) {
            this.select(key);
        }
    }

    /** Leaves a node selected and, once the preview has it, in view. */
    #reveal(key) {
        this.ui.selected = this.#scrollAfterRefresh = key;
    }

    addSection(group, type) {
        const node = createSection(this.state, group.hook, type);
        group.nodes.push(node);
        this.#reveal(node.key);
        this.commit([group.hook]);
    }

    addChild(parentKey, type) {
        const entry = find(this.state, parentKey);
        if (!entry) {
            return;
        }
        const child = isCore(entry.node) ? createSection(this.state, entry.node.childHook, type) : createBlock(this.state, sectionKeyOf(entry), type);
        entry.node.children.push(child);
        this.ui.expanded.add(parentKey);
        this.#reveal(child.key);
        this.commit([entry.group.hook]);
    }

    /** One click, one step to undo: the whole look of a style. */
    applyStyle(code) {
        const preset = this.state.theme.presets.find((item) => item.code === code);
        if (preset) {
            applyPreset(this.state.theme, preset);
            this.commit([], { inspector: false });
        }
    }

    toggleVisible(key) {
        const entry = find(this.state, key);
        if (entry) {
            entry.node.visible = !entry.node.visible;
            this.commit([entry.group.hook]);
        }
    }

    rename(key, name) {
        const entry = find(this.state, key);
        if (entry) {
            entry.node.name = name.trim().slice(0, NAME_LENGTH) || null;
            this.commit([entry.group.hook]);
        }
    }

    remove(key) {
        const entry = find(this.state, key);
        if (entry && !isCore(entry.node)) {
            entry.list.splice(entry.index, 1);
            this.#forgetLostSelection();
            this.commit([entry.group.hook]);
        }
    }

    move(key, index) {
        const entry = find(this.state, key);
        if (entry && index >= 0 && index < entry.list.length && index !== entry.index) {
            entry.list.splice(index, 0, ...entry.list.splice(entry.index, 1));
            this.commit([entry.group.hook]);
        }
    }

    /** Moves a block into another container. */
    transfer(key, parentKey, index) {
        const moved = transferNode(this.state, key, parentKey, index);
        if (moved) {
            this.ui.expanded.add(parentKey);
            this.ui.selected = moved.selected;
            this.commit(moved.hooks);
        }
    }

    duplicate(key) {
        const entry = find(this.state, key);
        if (entry && !isCore(entry.node)) {
            const copy = recreate(this.state, entry.node, [entry.node.type], sectionKeyOf(entry), entry.node.hook);
            entry.list.splice(entry.index + 1, 0, copy);
            this.#reveal(copy.key);
            this.commit([entry.group.hook]);
        }
    }

    copy(key) {
        const entry = find(this.state, key);
        if (entry && !isCore(entry.node)) {
            storage(localStorage, CLIPBOARD_KEY, JSON.stringify(entry.node));
        }
    }

    canPaste(key) {
        return null !== pasteTarget(this.state, this.#clipboard(), key);
    }

    paste(key) {
        const source = this.#clipboard();
        const target = pasteTarget(this.state, source, key);
        const copy = target && recreate(this.state, source, target.allowed, target.section, target.hook);
        if (!copy) {
            return;
        }
        target.list.splice(target.index, 0, copy);
        if (target.parent) {
            this.ui.expanded.add(target.parent.key);
        }
        this.#reveal(copy.key);
        this.commit([target.group.hook]);
    }

    #clipboard() {
        try {
            const node = JSON.parse(storage(localStorage, CLIPBOARD_KEY) ?? 'null');

            return 'string' === typeof node?.type ? node : null;
        } catch {
            return null;
        }
    }

    // --- rendering ---------------------------------------------------------------------------

    render({ sidebar = true, inspector = true } = {}) {
        this.#renderChrome();
        if (sidebar) {
            this.sidebar.render();
        }
        if (inspector) {
            this.inspector.render();
        }
        this.#syncPreview();
    }

    #renderChrome() {
        const { els, ui, state, history } = this;
        const mark = (attribute, value) => this.root.querySelectorAll(`[data-te-${attribute}]`).forEach((button) => button.classList.toggle('is-active', button.getAttribute(`data-te-${attribute}`) === value));
        mark('tab', ui.tab);
        mark('device', this.preview.device);
        els.inspect.classList.toggle('is-active', ui.inspecting);
        els.undo.disabled = !history.canUndo;
        els.redo.disabled = !history.canRedo;
        els.save.disabled = !state.hasDraft;
        els.badge.textContent = this.t(state.hasDraft ? 'unpublished' : 'published');
        els.badge.className = `badge ${state.hasDraft ? 'bg-yellow-lt' : 'bg-green-lt'}`;
        renderAssistantNotice(this);
    }

    #openPagePicker() {
        this.popover.toggle(this.els.pageBtn, () => picker(this, this.config.pages, {
            placeholder: this.t('search_pages'),
            onPick: (code) => code !== this.config.page && this.leaveTo(this.config.pages.find((page) => page.code === code).url),
        }));
    }

    #openLocalePicker() {
        this.popover.toggle(this.els.localeBtn, () => picker(this, this.config.locales.map(({ code, name }) => ({ code, label: name, icon: 'tabler:language' })), {
            placeholder: this.t('language'),
            onPick: (code) => this.switchLocale(code),
        }));
    }

    #openMoreMenu() {
        this.popover.toggle(this.els.more, () => {
            const discard = menuItem(this, this.t('discard'), 'tabler:rotate', () => {
                // Second click confirms: a native confirm() would block the page.
                if ('1' === discard.dataset.armed) {
                    this.popover.close();
                    this.discard();
                } else {
                    discard.dataset.armed = '1';
                    discard.lastChild.textContent = this.t('discard_confirm');
                }
            }, { class: 'te-picker-item is-danger', disabled: !this.state.hasDraft });

            return [
                menuItem(this, this.t('view_store'), 'tabler:external-link', () => {
                    this.popover.close();
                    window.open(this.state.storeUrl, '_blank', 'noopener');
                }),
                menuItem(this, this.t('shortcuts'), 'tabler:keyboard', () => {
                    this.popover.close();
                    openShortcuts(this);
                }),
                menuItem(this, this.t('versions'), 'tabler:history', () => {
                    this.popover.close();
                    openVersions(this);
                }),
                discard,
            ];
        }, { placement: 'bottom-end', className: 'te-menu' });
    }

    /** Escape: closes what is open on top, or clears the selection. */
    dismiss() {
        const dialog = [...this.els.layer.querySelectorAll('.te-backdrop[data-dismissible]')].at(-1);
        if (dialog) {
            dialog.remove();
        } else if (this.popover.isOpen) {
            this.popover.close();
        } else if (this.ui.selected) {
            this.select(null);
        }
    }

    // --- preview -----------------------------------------------------------------------------

    #syncPreview() {
        if (!this.state) {
            return;
        }
        const nodes = {};
        for (const { node, list } of walk(this.state)) {
            const index = list.indexOf(node);
            nodes[node.key] = { label: displayName(node), canRemove: !isCore(node), canDuplicate: !isCore(node), canMoveUp: index > 0, canMoveDown: index < list.length - 1 };
        }
        this.preview.post({
            type: 'te:meta',
            nodes,
            accent: getComputedStyle(this.root).getPropertyValue('--tblr-primary').trim() || '#206bc4',
            scale: this.preview.scale,
            titles: { up: this.t('move_up'), down: this.t('move_down'), duplicate: this.t('duplicate'), toggle: this.t('hide'), remove: this.t('remove') },
        });
    }

    #receive({ type, key, action, shift }) {
        // Locked, it still has to answer the page that is loading.
        if (!this.state || (this.root.inert && 'te:ready' !== type)) {
            return;
        }
        const { selected } = this.ui;

        switch (type) {
            case 'te:ready':
                this.#syncPreview();
                this.preview.post({ type: 'te:inspect', on: this.ui.inspecting });
                this.preview.post({ type: 'te:select', key: selected, scroll: true });
                break;
            case 'te:refreshed':
                this.#syncPreview();
                this.preview.post({ type: 'te:select', key: selected, scroll: null !== this.#scrollAfterRefresh && this.#scrollAfterRefresh === selected });
                this.#scrollAfterRefresh = null;
                break;
            case 'te:select':
                this.popover.close();
                this.select(key, { fromPreview: true });
                break;
            case 'te:key':
                runShortcut(this, key, { ctrl: 'escape' !== key, shift });
                break;
            case 'te:action':
                this.#toolbarAction(key, action);
                break;
        }
    }

    #toolbarAction(key, action) {
        const index = find(this.state, key)?.index;
        if (undefined === index) {
            return;
        }
        ({
            up: () => this.move(key, index - 1),
            down: () => this.move(key, index + 1),
            duplicate: () => this.duplicate(key),
            toggle: () => this.toggleVisible(key),
            remove: () => this.remove(key),
        })[action]?.();
    }

    // --- events ------------------------------------------------------------------------------

    #listen() {
        const { els, root, ui } = this;
        const { signal } = this.lifetime;
        const ready = (callback) => (event) => this.state && !root.inert && callback(event);

        root.querySelectorAll('[data-te-tab]').forEach((tab) => tab.addEventListener('click', ready(() => {
            ui.tab = tab.dataset.teTab;
            this.render();
        })));
        root.querySelectorAll('[data-te-device]').forEach((button) => button.addEventListener('click', ready(() => {
            this.preview.setDevice(button.dataset.teDevice);
            this.#renderChrome();
            // The page reflows at the new width: bring the selected section back into view.
            setTimeout(() => this.preview.post({ type: 'te:select', key: ui.selected, scroll: true }), 250);
        })));
        els.inspect.addEventListener('click', ready(() => {
            ui.inspecting = !ui.inspecting;
            this.#renderChrome();
            this.preview.post({ type: 'te:inspect', on: ui.inspecting });
        }));
        els.undo.addEventListener('click', ready(() => this.undo()));
        els.redo.addEventListener('click', ready(() => this.redo()));
        els.save.addEventListener('click', ready(() => this.publish()));
        els.more.addEventListener('click', ready(() => this.#openMoreMenu()));
        // These work without a state too: they are the way out of a page with nothing to preview.
        els.pageBtn.addEventListener('click', () => this.#openPagePicker());
        els.localeBtn.addEventListener('click', () => this.#openLocalePicker());

        document.addEventListener('mousedown', (event) => {
            if (!this.popover.contains(event.target) && !event.target.closest('[data-te-opener]')) {
                this.popover.close();
            }
        }, { signal });
        document.addEventListener('keydown', ready((event) => {
            const typing = event.target.matches?.(TYPING) ?? false;
            if (runShortcut(this, event.key.toLowerCase(), { ctrl: event.ctrlKey || event.metaKey, shift: event.shiftKey, typing })) {
                event.preventDefault();
            }
        }), { signal });
        root.addEventListener('input', () => { this.#wroteAt = Date.now(); }, { signal });
        window.addEventListener('blur', () => this.popover.close(), { signal });
        // Back from signing in again in another tab, or from being offline.
        window.addEventListener('focus', () => (this.saver.dirty ? this.saver.flush() : this.watcher.check()), { signal });
        window.addEventListener('beforeunload', (event) => this.saver.dirty && event.preventDefault(), { signal });
    }
}
