const LIMIT = 100;
const MERGE_MS = 1000;

/** Snapshots to undo and redo. Changes in a row with the same tag, such as typing a text, are one step. */
export class History {
    constructor(snapshot) {
        this.stack = [snapshot];
        this.index = 0;
        this.tag = null;
        this.at = 0;
    }

    get canUndo() {
        return this.index > 0;
    }

    get canRedo() {
        return this.index < this.stack.length - 1;
    }

    push(snapshot, tag = null, now = Date.now()) {
        if (null !== tag && tag === this.tag && now - this.at < MERGE_MS) {
            this.stack[this.index] = snapshot;
        } else {
            this.stack.length = this.index + 1;
            this.stack.push(snapshot);
            if (this.stack.length > LIMIT) {
                this.stack.shift();
            }
            this.index = this.stack.length - 1;
        }
        this.tag = tag;
        this.at = now;
    }

    undo() {
        return this.canUndo ? this.#go(this.index - 1) : null;
    }

    redo() {
        return this.canRedo ? this.#go(this.index + 1) : null;
    }

    #go(index) {
        this.index = index;
        this.tag = null;

        return this.stack[index];
    }
}
