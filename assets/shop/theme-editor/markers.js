// Sections and blocks are delimited by HTML comments, so the page keeps its real layout.
const PATTERN = /^(\/?)te-(node|hook):(.+)$/;

/** The marked parts of a page, by key. One whose end is missing is left out. */
export function readMarkers(root) {
    const found = { node: new Map(), hook: new Map() };
    const open = new Map();
    const walker = root.ownerDocument.createTreeWalker(root, NodeFilter.SHOW_COMMENT);
    while (walker.nextNode()) {
        const comment = walker.currentNode;
        const [, closing, kind, id] = PATTERN.exec(comment.data) ?? [];
        if (!kind) {
            continue;
        }
        if (!closing) {
            // Set now to keep the document order, which puts parents before their children.
            found[kind].set(id, null);
            open.set(`${kind}:${id}`, comment);
        } else if (open.has(`${kind}:${id}`)) {
            found[kind].set(id, { start: open.get(`${kind}:${id}`), end: comment });
        }
    }
    for (const map of Object.values(found)) {
        map.forEach((entry, id) => entry || map.delete(id));
    }

    return { nodes: found.node, hooks: found.hook };
}

/** Everything between the two comments; null when they left the page. */
export function rangeOf(entry) {
    if (!entry?.start.isConnected || !entry.end.isConnected) {
        return null;
    }
    const range = entry.start.ownerDocument.createRange();
    range.setStartAfter(entry.start);
    range.setEndBefore(entry.end);

    return range;
}

/** The key of the deepest marked node that contains the element. */
export function nodeAt(nodes, element) {
    let found = null;
    for (const [key, { start, end }] of nodes) {
        if ((start.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING) && (end.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_PRECEDING)) {
            // Parents come first, so the last match is the deepest.
            found = key;
        }
    }

    return found;
}
