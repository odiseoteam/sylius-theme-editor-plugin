const ICONS = {
    up: 'M12 5v14M18 11l-6-6M6 11l6-6',
    down: 'M12 5v14M18 13l-6 6M6 13l6 6',
    duplicate: 'M8 10a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-8a2 2 0 0 1-2-2zM16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2',
    toggle: 'M10.585 10.587a2 2 0 0 0 2.829 2.828M16.681 16.673A8.717 8.717 0 0 1 12 18c-3.6 0-6.6-2-9-6 1.272-2.12 2.712-3.678 4.32-4.674m2.86-1.146A9.055 9.055 0 0 1 12 6c3.6 0 6.6 2 9 6-.666 1.11-1.379 2.067-2.138 2.87M3 3l18 18',
    remove: 'M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3',
};
const TAG_HEIGHT = 24;
const TOOLBAR_HEIGHT = 48;

/** The boxes drawn over the hovered and the selected node, and the toolbar of the selected one. */
export class Overlay {
    #frame = null;

    /** @param rectOf the place of a node in the window, or null when it shows nothing */
    constructor(rectOf) {
        this.rectOf = rectOf;
        this.nodes = {};
        this.hovered = null;
        this.selected = null;

        this.element = document.createElement('div');
        this.element.id = 'te-overlay';
        this.element.innerHTML = `
            <div class="te-box te-box--hover"><span class="te-tag"></span></div>
            <div class="te-box te-box--selected"><span class="te-tag"></span><div class="te-toolbar">${
                Object.entries(ICONS).map(([action, path]) => `<button type="button" data-action="${action}"><svg viewBox="0 0 24 24"><path d="${path}"/></svg></button>`).join('')
            }</div></div>`;
        [this.hoverBox, this.selectedBox] = this.element.children;
        this.toolbar = this.selectedBox.querySelector('.te-toolbar');
        document.body.append(this.element);
        this.#draw();
    }

    /** What the editor knows of each node, its color, its scale and its texts. */
    update({ nodes, accent, scale, titles }) {
        this.nodes = nodes;
        this.element.style.setProperty('--te-accent', accent);
        // The editor may show the page scaled down: keep the tag and the toolbar at a readable size.
        this.element.style.setProperty('--te-zoom', String(1 / scale));
        for (const [action, title] of Object.entries(titles)) {
            const button = this.#button(action);
            button.title = title;
            button.setAttribute('aria-label', title);
        }
        this.select(this.selected);
    }

    select(key) {
        this.selected = key;
        const { canMoveUp, canMoveDown, canDuplicate, canRemove } = this.nodes[key] ?? {};
        this.#button('up').hidden = !canMoveUp;
        this.#button('down').hidden = !canMoveDown;
        this.#button('duplicate').hidden = !canDuplicate;
        this.#button('remove').hidden = !canRemove;
    }

    destroy() {
        cancelAnimationFrame(this.#frame);
        this.element.remove();
    }

    #button(action) {
        return this.toolbar.querySelector(`[data-action="${action}"]`);
    }

    #draw() {
        this.#place(this.hoverBox, this.hovered !== this.selected ? this.hovered : null);
        this.#place(this.selectedBox, this.selected);
        this.#frame = requestAnimationFrame(() => this.#draw());
    }

    #place(box, key) {
        const rect = key ? this.rectOf(key) : null;
        box.style.display = rect ? 'block' : 'none';
        if (!rect) {
            return;
        }
        for (const side of ['top', 'left', 'width', 'height']) {
            box.style[side] = `${rect[side]}px`;
        }
        box.classList.toggle('is-tag-inside', rect.top < TAG_HEIGHT);
        box.classList.toggle('is-toolbar-inside', rect.bottom > window.innerHeight - TOOLBAR_HEIGHT);
        box.querySelector('.te-tag').textContent = this.nodes[key]?.label ?? '';
    }
}
