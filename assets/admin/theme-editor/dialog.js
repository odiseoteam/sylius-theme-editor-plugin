import { h } from './dom.js';

/** A dialog over the editor. Returns the function that closes it. */
export function openDialog(editor, title, content, { className = '', dismissible = true } = {}) {
    const close = () => backdrop.remove();
    const backdrop = h('div', { class: 'te-backdrop', 'data-dismissible': dismissible, onclick: (event) => dismissible && event.target === backdrop && close() },
        h('div', { class: `te-dialog ${className}`, role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
            h('div', { class: 'te-dialog-head' },
                title,
                dismissible && h('button', { type: 'button', class: 'te-icon-btn', 'aria-label': editor.t('close'), html: editor.icon('tabler:x'), onclick: close }),
            ),
            ...content,
        ),
    );
    editor.els.layer.append(backdrop);

    return close;
}
