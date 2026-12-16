/** Builds an element. `html` sets its inner HTML, `on*` adds a listener, null and false are left out. */
export function h(tag, attributes = {}, ...children) {
    const element = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) {
        if (null === value || undefined === value || false === value) {
            continue;
        }
        if ('html' === name) {
            element.innerHTML = value;
        } else if (name.startsWith('on')) {
            element.addEventListener(name.slice(2), value);
        } else {
            element.setAttribute(name, true === value ? '' : value);
        }
    }
    element.append(...children.filter((child) => null !== child && undefined !== child && false !== child));

    return element;
}

/** Reads (no value), writes or removes (null) a key. A blocked storage is an empty one. */
export function storage(area, key, value) {
    try {
        if (undefined === value) {
            return area.getItem(key);
        }
        null === value ? area.removeItem(key) : area.setItem(key, value);
    } catch (error) {
        console.warn(error);
    }

    return null;
}
