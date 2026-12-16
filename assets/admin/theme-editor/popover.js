import { h } from './dom.js';

const MARGIN = 8;
const GAP = 6;

/** The one menu or picker open at a time. Clicks on an opener are left to it, so it can close its own. */
export class Popover {
    #element = null;

    constructor(layer) {
        this.layer = layer;
    }

    get isOpen() {
        return null !== this.#element;
    }

    contains(target) {
        return this.#element?.contains(target) ?? false;
    }

    close() {
        this.#element?.remove();
        this.#element = null;
    }

    /** Opens it next to the anchor, or closes the one that is open. */
    toggle(anchor, content, options) {
        this.isOpen ? this.close() : this.open(anchor, content(), options);
    }

    /** @param placement bottom | bottom-end | below (as wide as the anchor) | right */
    open(anchor, content, { placement = 'bottom', className = '', focus = true } = {}) {
        this.close();
        this.#element = h('div', { class: `te-popover ${className}`, role: 'dialog' }, ...content);
        this.layer.append(this.#element);

        const rect = anchor.getBoundingClientRect();
        if ('below' === placement) {
            this.#element.style.width = `${rect.width}px`;
        }
        const { offsetWidth: width, offsetHeight: height } = this.#element;
        const left = {
            bottom: rect.left + rect.width / 2 - width / 2,
            'bottom-end': rect.right - width,
            below: rect.left,
            right: rect.right + 12,
        }[placement];
        const top = 'right' === placement ? rect.top - 48 : rect.bottom + GAP;
        const clamp = (value, max) => Math.max(MARGIN, Math.min(value, max));
        this.#element.style.left = `${clamp(left, window.innerWidth - width - MARGIN)}px`;
        this.#element.style.top = `${clamp(top, window.innerHeight - height - MARGIN)}px`;
        if (focus) {
            this.#element.querySelector('input')?.focus();
        }
    }
}
