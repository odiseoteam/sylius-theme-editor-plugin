// Runs inside the preview iframe: reports clicks to the editor and applies the HTML it sends.
(() => {
    if (window.parent === window) {
        return;
    }

    const origin = window.location.origin;
    const send = (message) => window.parent.postMessage(message, origin);
    let selected = null;

    const sectionOf = (target) => target instanceof Element ? target.closest('[data-te-section]') : null;

    const select = (id, scroll) => {
        document.querySelectorAll('[data-te-section].te-selected').forEach((el) => el.classList.remove('te-selected'));
        selected = id;
        const el = id ? document.querySelector(`[data-te-section="${CSS.escape(id)}"]`) : null;
        if (!el) {
            return;
        }
        el.classList.add('te-selected');
        if (scroll) {
            // scrollIntoView would also scroll the editor page that holds the iframe.
            window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY, behavior: 'smooth' });
        }
    };

    document.addEventListener('mouseover', (event) => {
        document.querySelectorAll('.te-hover').forEach((el) => el.classList.remove('te-hover'));
        sectionOf(event.target)?.classList.add('te-hover');
    });

    // While editing, a click selects the section instead of following links or submitting forms.
    document.addEventListener('click', (event) => {
        const section = sectionOf(event.target);
        if (!section) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        select(section.dataset.teSection, false);
        send({ type: 'te:select', id: section.dataset.teSection });
    }, true);

    window.addEventListener('message', (event) => {
        if (event.origin !== origin || typeof event.data !== 'object' || event.data === null) {
            return;
        }
        const { type } = event.data;
        if (type === 'te:labels') {
            Object.entries(event.data.labels).forEach(([id, label]) => {
                const el = document.querySelector(`[data-te-section="${CSS.escape(id)}"]`);
                if (el) {
                    el.dataset.teLabel = label;
                }
            });
        }
        if (type === 'te:replace-hook') {
            const current = document.querySelector(`[data-te-hook="${CSS.escape(event.data.hook)}"]`);
            if (current) {
                current.outerHTML = event.data.html;
            }
            select(selected, false);
            send({ type: 'te:replaced' });
        }
        if (type === 'te:select') {
            select(event.data.id, event.data.scroll !== false);
        }
    });

    send({ type: 'te:ready' });
})();
