const serializeBlock = (node) => ({
    id: node.id,
    type: node.type,
    visible: node.visible,
    values: node.values,
    label: node.name,
    bindings: node.bindings,
    blocks: node.children.map(serializeBlock),
});

function serializeSection(node) {
    const section = { id: node.id, type: node.type, visible: node.visible, values: node.values, label: node.name };

    return 'custom' === node.kind ? { ...section, blocks: node.children.map(serializeBlock) } : section;
}

/** What the server needs of each hook of the page, the ones of core sections included. */
export function serializeZones(state) {
    const zones = {};
    const collect = (hook, nodes) => {
        zones[hook] = nodes.map(serializeSection);
        nodes.filter((node) => node.childHook).forEach((node) => collect(node.childHook, node.children));
    };
    state.groups.forEach((group) => collect(group.hook, group.nodes));

    return zones;
}
