import { Controller } from '@hotwired/stimulus';
import { nodeAt, rangeOf, readMarkers } from '../theme-editor/markers.js';
import { Overlay } from '../theme-editor/overlay.js';
import { refreshPage } from '../theme-editor/refresh.js';

const SHORTCUTS = ['z', 'y', 's'];
const TYPING = 'input, textarea, select, [contenteditable=""], [contenteditable="true"]';
const SCROLL_MARGIN = 96;

/** Runs inside the editor's frame: reports what is clicked, shows what is selected, swaps what changed. */
export default class extends Controller {
    connect() {
        if (window.parent === window) {
            return;
        }
        this.inspecting = true;
        this.refreshes = 0;
        this.lifetime = new AbortController();
        this.overlay = new Overlay((key) => this.#rectOf(key));
        this.#readMarkers();
        this.#listen();
        this.#watch();
        document.documentElement.classList.add('te-inspecting');
        this.#send({ type: 'te:ready' });
    }

    disconnect() {
        this.lifetime?.abort();
        this.overlay?.destroy();
        document.documentElement.classList.remove('te-inspecting');
    }

    #send(message) {
        window.parent.postMessage(message, window.location.origin);
    }

    #readMarkers() {
        const { nodes, hooks } = readMarkers(document.body);
        this.nodes = nodes;
        this.hooks = hooks;
    }

    #rectOf(key) {
        const rect = rangeOf(this.nodes.get(key))?.getBoundingClientRect();

        return rect && (rect.width > 0 || rect.height > 0) ? rect : null;
    }

    #select(key, scroll) {
        this.overlay.select(key);
        const rect = key && scroll ? this.#rectOf(key) : null;
        if (rect && (rect.top < 0 || rect.top > window.innerHeight * 0.7)) {
            // scrollIntoView would also scroll the editor page that holds the frame.
            window.scrollTo({ top: rect.top + window.scrollY - SCROLL_MARGIN, behavior: 'smooth' });
        }
    }

    async #refresh(hooks, url) {
        const current = ++this.refreshes;
        try {
            if (await refreshPage(url, hooks, this.hooks, () => current === this.refreshes)) {
                this.#readMarkers();
                this.#send({ type: 'te:refreshed' });
            }
        } catch (error) {
            console.error(error);
            this.#send({ type: 'te:refresh-failed' });
        }
    }

    #receive({ type, key, on, scroll, hooks, url, ...rest }) {
        switch (type) {
            case 'te:meta':
                this.overlay.update(rest);
                break;
            case 'te:select':
                this.#select(key, scroll);
                break;
            case 'te:hover':
                this.overlay.hovered = this.inspecting ? key : null;
                break;
            case 'te:inspect':
                this.inspecting = on;
                this.overlay.hovered = null;
                document.documentElement.classList.toggle('te-inspecting', on);
                break;
            case 'te:refresh':
                this.#refresh(hooks, url);
                break;
        }
    }

    /** A live component that renders again brings its own markers. */
    #watch() {
        let frame = null;
        const observer = new MutationObserver((mutations) => {
            if (null === frame && mutations.some(({ target }) => !this.overlay.element.contains(target))) {
                frame = requestAnimationFrame(() => {
                    frame = null;
                    this.#readMarkers();
                });
            }
        });
        observer.observe(document.body, { childList: true, subtree: true });
        this.lifetime.signal.addEventListener('abort', () => {
            observer.disconnect();
            cancelAnimationFrame(frame);
        });
    }

    #listen() {
        const { signal } = this.lifetime;

        window.addEventListener('message', (event) => {
            if (event.origin === window.location.origin && event.source === window.parent && event.data && 'object' === typeof event.data) {
                this.#receive(event.data);
            }
        }, { signal });

        document.addEventListener('mousemove', (event) => {
            if (this.inspecting && !this.overlay.element.contains(event.target)) {
                this.overlay.hovered = nodeAt(this.nodes, event.target);
            }
        }, { passive: true, signal });
        document.documentElement.addEventListener('mouseleave', () => {
            this.overlay.hovered = null;
        }, { signal });

        document.addEventListener('click', (event) => this.#click(event), { capture: true, signal });
        document.addEventListener('submit', (event) => event.preventDefault(), { capture: true, signal });
        document.addEventListener('keydown', (event) => this.#keydown(event), { signal });
    }

    #click(event) {
        const button = event.target.closest?.('#te-overlay [data-action]');
        const key = !button && this.inspecting ? nodeAt(this.nodes, event.target) : null;
        if (button || key) {
            event.preventDefault();
            event.stopPropagation();
        } else if (event.target.closest?.('a[href]')) {
            // The preview stays on the page being edited.
            event.preventDefault();
        }

        if (button) {
            this.#send({ type: 'te:action', key: this.overlay.selected, action: button.dataset.action });
        } else if (key) {
            this.#select(key, false);
            this.#send({ type: 'te:select', key });
        }
    }

    #keydown(event) {
        const key = event.key.toLowerCase();
        const typing = event.target.matches?.(TYPING);
        if ('escape' === key) {
            this.#send({ type: 'te:key', key, shift: false });
        } else if ((event.ctrlKey || event.metaKey) && SHORTCUTS.includes(key) && (!typing || 's' === key)) {
            event.preventDefault();
            this.#send({ type: 'te:key', key, shift: event.shiftKey });
        }
    }
}
