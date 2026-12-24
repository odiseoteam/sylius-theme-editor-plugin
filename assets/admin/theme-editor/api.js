export class RequestError extends Error {
    constructor(status) {
        super(`The server answered ${status}`);
        this.status = status;
    }
}

/** Someone changed the same part of the theme meanwhile. Nothing was saved. */
export class ConflictError extends RequestError {
    /** @param revisions the current one of each zone that changed */
    constructor(revisions) {
        super(409);
        this.revisions = revisions;
    }
}

/** The administrator was signed out: the request ended in the login page. */
export class SessionExpiredError extends Error {}

const withQuery = (url, parameters) => {
    const query = new URLSearchParams(Object.entries(parameters).filter(([, value]) => null !== value && undefined !== value)).toString();

    return '' === query ? url : `${url}${url.includes('?') ? '&' : '?'}${query}`;
};

/** The requests of the editor. The addresses and the token come in its configuration. */
export class Api {
    constructor(config) {
        this.config = config;
        this.csrf = config.csrf;
        this.view = {};
    }

    /** @param view what the page is previewed with, and in which language */
    async state({ resource = null, locale = null } = {}) {
        const state = await this.#get(this.config.state, { resource, locale });
        this.view = { resource, locale };

        return state;
    }

    /** @param view the one of state(): the answer brings its address, signed again */
    saveDraft(body, { resource = null, locale = null } = {}) {
        return this.#write('PUT', withQuery(this.config.draft, { resource, locale }), body);
    }

    /** @param revisions the one of each zone on screen: publishing something else is a conflict */
    publish(revisions) {
        return this.#write('POST', this.config.publish, { revisions });
    }

    discard() {
        return this.#write('POST', this.config.discard);
    }

    /** What says whether the draft is still the one on screen. */
    revisions() {
        return this.#get(this.config.revisions);
    }

    /**
     * Brings back the draft there was before an assistant changed it.
     *
     * @param revision the one of its changes on screen: undoing something else is a conflict
     */
    undoAssistant(revision) {
        return this.#write('POST', this.config.undo_assistant, { revision });
    }

    /** What was published, the newest first. */
    async versions() {
        return (await this.#get(this.config.versions)).versions;
    }

    /** @param replaceDraft when false, unpublished changes are a conflict */
    restore(url, replaceDraft) {
        return this.#write('POST', url, { replaceDraft });
    }

    /** The resources of a type that match a text in a language. */
    async links(type, query, locale) {
        return (await this.#get(this.config.links, { type, q: query, locale })).items;
    }

    /** The name of what a stored link points to; null when it is gone. */
    async linkLabel(value, locale) {
        return (await this.#get(this.config.links, { value, locale })).label;
    }

    async media() {
        return (await this.#get(this.config.media)).items;
    }

    upload(file) {
        const body = new FormData();
        body.append('file', file);

        return this.#write('POST', this.config.media, body);
    }

    #get(url, parameters = {}) {
        return this.#request(withQuery(url, parameters), { method: 'GET' });
    }

    async #write(method, url, body) {
        const isForm = body instanceof FormData;
        const options = { method, body: undefined === body || isForm ? body : JSON.stringify(body), headers: isForm ? {} : { 'Content-Type': 'application/json' } };
        try {
            return await this.#request(url, options);
        } catch (error) {
            if (403 !== error.status) {
                throw error;
            }
            // Signing in again, in another tab, changes the token this page was rendered with.
            // Asked for what is on screen: another view may have nothing to preview, and no answer.
            this.csrf = (await this.state(this.view)).csrf;

            return this.#request(url, options);
        }
    }

    async #request(url, { method, body, headers = {} }) {
        const response = await fetch(url, { method, body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': this.csrf, ...headers } });
        if (response.redirected || (response.ok && !response.headers.get('Content-Type')?.includes('json'))) {
            throw new SessionExpiredError('The session has ended');
        }
        if (409 === response.status) {
            throw new ConflictError((await response.json()).revisions);
        }
        if (!response.ok) {
            throw new RequestError(response.status);
        }

        return response.json();
    }
}
