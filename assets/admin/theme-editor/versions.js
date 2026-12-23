import { openDialog } from './dialog.js';
import { h } from './dom.js';

/** Writes dates in the language of the page, or the one of the browser when there is none it knows. */
function dateFormat() {
    const options = { dateStyle: 'medium', timeStyle: 'short' };
    try {
        return new Intl.DateTimeFormat(document.documentElement.lang.replaceAll('_', '-') || undefined, options);
    } catch {
        return new Intl.DateTimeFormat(undefined, options);
    }
}

/** The published versions of the channel. One can be brought back as a draft. */
export async function openVersions(editor) {
    editor.setStatus(editor.t('loading'));
    const versions = await editor.versions();
    // Another dialog may have opened meanwhile, and its question comes first.
    if (!versions || editor.els.layer.querySelector('.te-backdrop')) {
        return;
    }
    editor.setStatus('');
    const format = dateFormat();

    const restoreButton = (version, titleId) => {
        const button = h('button', {
            type: 'button',
            class: 'btn btn-sm',
            'aria-describedby': titleId,
            onclick: async ({ detail }) => {
                // The rest of a double click must not confirm what nobody has read.
                if (detail > 1) {
                    return;
                }
                if (await editor.restore(version, '1' === button.dataset.armed)) {
                    close();
                } else {
                    // Second click confirms, as when discarding.
                    button.dataset.armed = '1';
                    button.classList.add('btn-danger');
                    button.textContent = editor.t('version_replace');
                    button.focus();
                }
            },
        }, editor.t('version_restore'));

        return button;
    };
    const row = (version, index) => {
        const titleId = `te-version-${version.id}`;
        const details = [version.author, version.changes.join(', ')].filter(Boolean).join(' · ');

        return h('li', { class: 'te-version' },
            h('div', { class: 'te-version-text' },
                h('div', { class: 'te-version-title', id: titleId }, version.publishedAt ? format.format(new Date(version.publishedAt)) : editor.t('version_first')),
                '' !== details && h('div', { class: 'te-version-details' }, details),
            ),
            0 === index ? h('span', { class: 'badge bg-green-lt' }, editor.t('version_current')) : restoreButton(version, titleId),
        );
    };

    const close = openDialog(editor, editor.t('versions'), [
        versions.length > 0 ? h('ul', { class: 'te-versions' }, ...versions.map(row)) : h('p', { class: 'te-dialog-text' }, editor.t('versions_empty')),
    ]);
}
