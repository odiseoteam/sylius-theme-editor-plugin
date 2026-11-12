// Runs inside the preview iframe. Sections and blocks are delimited by HTML comments, so the page
// keeps its real layout; this script draws the hover and selection overlays over them, reports
// clicks to the editor and swaps the hooks the editor asks to refresh.
(() => {
    if (window.parent === window) {
        return;
    }

    const origin = window.location.origin;
    const send = (message) => window.parent.postMessage(message, origin);

    const ICONS = {
        up: 'M12 5v14M18 11l-6-6M6 11l6-6',
        down: 'M12 5v14M18 13l-6 6M6 13l6 6',
        duplicate: 'M8 10a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-8a2 2 0 0 1-2-2zM16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2',
        toggle: 'M10.585 10.587a2 2 0 0 0 2.829 2.828M16.681 16.673A8.717 8.717 0 0 1 12 18c-3.6 0-6.6-2-9-6 1.272-2.12 2.712-3.678 4.32-4.674m2.86-1.146A9.055 9.055 0 0 1 12 6c3.6 0 6.6 2 9 6-.666 1.11-1.379 2.067-2.138 2.87M3 3l18 18',
        remove: 'M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3',
    };
    // Defaults; the editor sends them translated.
    const TITLES = { up: 'Move up', down: 'Move down', duplicate: 'Duplicate', toggle: 'Hide', remove: 'Remove' };

    const nodes = new Map();
    const hooks = new Map();
    let meta = {};
    let selected = null;
    let hovered = null;
    let inspecting = true;
    let refreshSequence = 0;

    // --- markers -----------------------------------------------------------------------------

    function readMarkers(doc, nodeMap, hookMap) {
        nodeMap.clear();
        hookMap.clear();
        const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_COMMENT);
        while (walker.nextNode()) {
            const comment = walker.currentNode;
            const [, closing, kind, id] = /^(\/?)te-(node|hook):(.+)$/.exec(comment.data) ?? [];
            if (!kind) {
                continue;
            }
            const map = 'node' === kind ? nodeMap : hookMap;
            if (!closing) {
                map.set(id, { start: comment, end: null });
            } else if (map.has(id)) {
                map.get(id).end = comment;
            }
        }
    }

    function rangeOf(doc, entry) {
        if (!entry?.end || !entry.start.isConnected || !entry.end.isConnected) {
            return null;
        }
        const range = doc.createRange();
        range.setStartAfter(entry.start);
        range.setEndBefore(entry.end);

        return range;
    }

    function rectOf(key) {
        const rect = rangeOf(document, nodes.get(key))?.getBoundingClientRect();

        return rect && (rect.width > 0 || rect.height > 0) ? rect : null;
    }

    // The deepest marked node that contains the element.
    function nodeAt(target) {
        let found = null;
        for (const [key, entry] of nodes) {
            if (!entry.end) {
                continue;
            }
            const after = entry.start.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_FOLLOWING;
            const before = entry.end.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_PRECEDING;
            if (after && before && (!found || (nodes.get(found).start.compareDocumentPosition(entry.start) & Node.DOCUMENT_POSITION_FOLLOWING))) {
                found = key;
            }
        }

        return found;
    }

    // --- overlay -----------------------------------------------------------------------------

    const overlay = document.createElement('div');
    overlay.id = 'te-overlay';
    overlay.innerHTML = `
        <div class="te-box te-box--hover"><span class="te-tag"></span></div>
        <div class="te-box te-box--selected"><span class="te-tag"></span><div class="te-toolbar">${
            Object.entries(ICONS).map(([action, path]) => `<button type="button" data-action="${action}" title="${TITLES[action]}" aria-label="${TITLES[action]}"><svg viewBox="0 0 24 24"><path d="${path}"/></svg></button>`).join('')
        }</div></div>`;
    document.body.append(overlay);
    const [hoverBox, selectedBox] = overlay.children;
    const toolbar = selectedBox.querySelector('.te-toolbar');

    function place(box, key) {
        const rect = key ? rectOf(key) : null;
        if (!rect) {
            box.style.display = 'none';

            return;
        }
        box.style.display = 'block';
        box.style.top = `${rect.top}px`;
        box.style.left = `${rect.left}px`;
        box.style.width = `${rect.width}px`;
        box.style.height = `${rect.height}px`;
        box.classList.toggle('is-tag-inside', rect.top < 24);
        box.classList.toggle('is-toolbar-inside', rect.bottom > window.innerHeight - 48);
        box.querySelector('.te-tag').textContent = meta[key]?.label ?? '';
    }

    function draw() {
        place(hoverBox, inspecting && hovered !== selected ? hovered : null);
        place(selectedBox, selected);
        requestAnimationFrame(draw);
    }

    function updateToolbar() {
        const info = meta[selected] ?? {};
        toolbar.querySelector('[data-action="up"]').hidden = !info.canMoveUp;
        toolbar.querySelector('[data-action="down"]').hidden = !info.canMoveDown;
        toolbar.querySelector('[data-action="duplicate"]').hidden = !info.canDuplicate;
        toolbar.querySelector('[data-action="remove"]').hidden = !info.canRemove;
    }

    function select(key, scroll) {
        selected = key;
        updateToolbar();
        const rect = key && scroll ? rectOf(key) : null;
        if (rect && (rect.top < 0 || rect.top > window.innerHeight * 0.7)) {
            // scrollIntoView would also scroll the editor page that holds the iframe.
            window.scrollTo({ top: rect.top + window.scrollY - 96, behavior: 'smooth' });
        }
    }

    // --- refresh -----------------------------------------------------------------------------

    // Fetches this same page again and swaps only the hooks that changed, plus the theme styles.
    async function refresh(hookNames) {
        const sequence = ++refreshSequence;
        try {
            const response = await fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'theme-editor' } });
            if (!response.ok) {
                throw new Error(`Preview answered ${response.status}`);
            }
            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (sequence !== refreshSequence) {
                return;
            }

            const freshHooks = new Map();
            readMarkers(fresh, new Map(), freshHooks);
            for (const hook of hookNames) {
                const current = rangeOf(document, hooks.get(hook));
                const next = rangeOf(fresh, freshHooks.get(hook));
                if (!current || !next) {
                    throw new Error(`Hook ${hook} is not marked in the page`);
                }
                current.deleteContents();
                current.insertNode(document.importNode(next.cloneContents(), true));
            }

            const style = document.getElementById('te-theme-style');
            const freshStyle = fresh.getElementById('te-theme-style');
            if (style && freshStyle) {
                style.textContent = freshStyle.textContent;
            }

            readMarkers(document, nodes, hooks);
            send({ type: 'te:refreshed' });
        } catch (error) {
            console.error(error);
            window.location.reload();
        }
    }

    // --- events ------------------------------------------------------------------------------

    document.addEventListener('mousemove', (event) => {
        hovered = overlay.contains(event.target) ? hovered : nodeAt(event.target);
    }, { passive: true });
    document.documentElement.addEventListener('mouseleave', () => { hovered = null; });

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('#te-overlay [data-action]');
        if (button) {
            event.preventDefault();
            event.stopPropagation();
            send({ type: 'te:action', key: selected, action: button.dataset.action });

            return;
        }

        const key = inspecting ? nodeAt(event.target) : null;
        if (key) {
            event.preventDefault();
            event.stopPropagation();
            select(key, false);
            send({ type: 'te:select', key });
        } else if (event.target.closest?.('a[href]')) {
            // The preview stays on the page being edited.
            event.preventDefault();
        }
    }, true);

    document.addEventListener('submit', (event) => event.preventDefault(), true);

    document.addEventListener('keydown', (event) => {
        const key = event.key.toLowerCase();
        const typing = event.target.matches?.('input, textarea, select, [contenteditable=""], [contenteditable="true"]');
        if ((event.ctrlKey || event.metaKey) && ['z', 'y', 's'].includes(key) && !(typing && 's' !== key)) {
            event.preventDefault();
            send({ type: 'te:key', key, shift: event.shiftKey });
        } else if ('escape' === key) {
            send({ type: 'te:key', key, shift: false });
        }
    });

    window.addEventListener('message', (event) => {
        if (event.origin !== origin || event.source !== window.parent || typeof event.data !== 'object' || null === event.data) {
            return;
        }
        const { type } = event.data;
        if ('te:meta' === type) {
            meta = event.data.nodes;
            overlay.style.setProperty('--te-accent', event.data.accent);
            // The editor may show the page scaled down: keep the tag and the toolbar at a readable size.
            overlay.style.setProperty('--te-zoom', String(1 / event.data.scale));
            for (const [action, title] of Object.entries(event.data.titles ?? {})) {
                const button = toolbar.querySelector(`[data-action="${action}"]`);
                button?.setAttribute('title', title);
                button?.setAttribute('aria-label', title);
            }
            updateToolbar();
        } else if ('te:select' === type) {
            select(event.data.key, event.data.scroll);
        } else if ('te:hover' === type) {
            hovered = event.data.key;
        } else if ('te:inspect' === type) {
            inspecting = event.data.on;
            document.documentElement.classList.toggle('te-inspecting', inspecting);
        } else if ('te:refresh' === type) {
            refresh(event.data.hooks);
        }
    });

    readMarkers(document, nodes, hooks);
    document.documentElement.classList.add('te-inspecting');
    requestAnimationFrame(draw);
    send({ type: 'te:ready' });
})();
