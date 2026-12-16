/** Saves the draft a moment after the last change, one request at a time, and keeps what failed. */
export class DraftSaver {
    #hooks = new Set();
    #pending = Promise.resolve();
    #timer = null;
    #paused = false;

    constructor({ send, onStatus, onSaved, onError, delay = 300 }) {
        this.send = send;
        this.onStatus = onStatus;
        this.onSaved = onSaved;
        this.onError = onError;
        this.delay = delay;
        this.dirty = false;
    }

    /** @param hooks root hooks to refresh in the preview; none for a theme setting */
    change(hooks = []) {
        hooks.forEach((hook) => this.#hooks.add(hook));
        this.dirty = true;
        this.onStatus('saving');
        clearTimeout(this.#timer);
        this.#timer = setTimeout(() => this.flush(), this.delay);
    }

    /** Saves now. False when something is still unsaved. */
    async flush() {
        clearTimeout(this.#timer);
        this.#pending = this.#pending.then(() => this.#save());
        await this.#pending;

        return !this.dirty;
    }

    /** Keeps the changes without saving them, until resume(). */
    pause() {
        this.#paused = true;
    }

    resume() {
        this.#paused = false;

        return this.flush();
    }

    /** Forgets the unsaved changes, once the running request ends. */
    async reset() {
        clearTimeout(this.#timer);
        this.dirty = false;
        this.#hooks.clear();
        await this.#pending;
    }

    async #save() {
        if (!this.dirty || this.#paused) {
            return;
        }
        this.dirty = false;
        const hooks = [...this.#hooks];
        this.#hooks.clear();
        try {
            this.onSaved(await this.send(hooks), hooks);
        } catch (error) {
            hooks.forEach((hook) => this.#hooks.add(hook));
            this.dirty = true;
            this.onError(error);
        }
    }
}
