import { rangeOf, readMarkers } from './markers.js';

const STYLE_ID = 'te-theme-style';

/** Fetches the page again and swaps only the hooks that changed, plus the theme styles. */
export async function refreshPage(url, hookNames, hooks, isCurrent) {
    const response = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'theme-editor' } });
    if (!response.ok) {
        throw new Error(`The preview answered ${response.status}`);
    }
    const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
    if (!isCurrent()) {
        return false;
    }

    const freshHooks = readMarkers(fresh.body).hooks;
    const swaps = hookNames.map((name) => {
        const current = rangeOf(hooks.get(name));
        const next = rangeOf(freshHooks.get(name));
        if (!current || !next) {
            throw new Error(`The hook ${name} is not marked in the page`);
        }

        return { current, next };
    });
    for (const { current, next } of swaps) {
        current.deleteContents();
        current.insertNode(document.importNode(next.cloneContents(), true));
    }

    // The page's own requests take the token from its address: keep it the latest.
    window.history.replaceState(window.history.state, '', url);

    const style = document.getElementById(STYLE_ID);
    const freshStyle = fresh.getElementById(STYLE_ID);
    if (style && freshStyle) {
        style.textContent = freshStyle.textContent;
    }

    return true;
}
