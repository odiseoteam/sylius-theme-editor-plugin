/** Saves the draft a moment after the last change, one request at a time, and keeps what failed. */
export class DraftSaver {
    #hooks = new Set();
    #pending = Promise.resolve();
    #timer = null;
    #paused = false;
    #resets = 0;

    constructor({ send, onStatus, onSaved, onError, delay = 300 }) {
        this.send = send;
        this.onStatus = onStatus;
        this.onSaved = onSaved;
        this.onError = onError;
        this.delay = delay;
        this.dirty = false;
        this.sending = false;
        /** How many times something was sent. */
        this.sent = 0;
    }

    /** @param hooks root hooks to refresh in the preview; none for a theme setting */
    change(hooks = []) {
        hooks.forEach((hook) => this.#hooks.add(hook));
        this.dirty = true;
        this.onStatus('saving');
        clearTimeout(this.#timer);
        this.#timer = setTimeout(() => this.flush(), this.delay);
    }

    /**
     * Saves now, with what changes meanwhile. False when something could not be saved.
     *
     * @param task runs once everything is saved, before any later save
     */
    async flush(task = null) {
        clearTimeout(this.#timer);
        let saved = false;
        const run = this.#pending.then(async () => {
            do {
                saved = await this.#save();
            } while (saved && this.dirty);
            if (saved) {
                await task?.();
            }
        });
        this.#pending = run.catch(() => {});
        await run;

        return saved;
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
        this.#resets += 1;
        await this.#pending;
    }

    /** False when there are changes left that cannot be saved now. */
    async #save() {
        if (!this.dirty) {
            return true;
        }
        if (this.#paused) {
            return false;
        }
        this.dirty = false;
        const hooks = [...this.#hooks];
        this.#hooks.clear();
        const resets = this.#resets;
        // Whatever happens to changes that were forgotten meanwhile does not matter anymore.
        const isCurrent = () => resets === this.#resets;
        this.sending = true;
        this.sent += 1;
        try {
            const answer = await this.send(hooks);
            if (isCurrent()) {
                this.onSaved(answer, hooks);
            }
        } catch (error) {
            if (isCurrent()) {
                hooks.forEach((hook) => this.#hooks.add(hook));
                this.dirty = true;
                this.onError(error);
            }

            return !isCurrent();
        } finally {
            this.sending = false;
        }

        return true;
    }
}
