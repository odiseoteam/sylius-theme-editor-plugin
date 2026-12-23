import { SessionExpiredError } from './api.js';

/** Finds out that somebody else, or an assistant, changed the draft. It never gets in the way of who is editing. */
export class DraftWatcher {
    #asking = false;

    /**
     * @param ask reads what the draft is now
     * @param moment identifies what is on screen: null while something is being changed, and another one once it was
     * @param onAnswer gets an answer that is still about what is on screen
     */
    constructor({ ask, moment, onAnswer, onSessionExpired, interval = 10000, signal }) {
        this.ask = ask;
        this.moment = moment;
        this.onAnswer = onAnswer;
        this.onSessionExpired = onSessionExpired;
        this.timer = setInterval(() => this.check(), interval);
        signal.addEventListener('abort', () => this.stop());
    }

    async check() {
        const asked = this.moment();
        if (this.#asking || null === asked || 'visible' !== document.visibilityState) {
            return;
        }
        this.#asking = true;
        try {
            const answer = await this.ask();
            if (asked === this.moment()) {
                await this.onAnswer(answer);
            }
        } catch (error) {
            // Anything else is tried again in the next round: nobody asked for this.
            if (error instanceof SessionExpiredError) {
                this.stop();
                this.onSessionExpired(error);
            }
        } finally {
            this.#asking = false;
        }
    }

    stop() {
        clearInterval(this.timer);
    }
}
