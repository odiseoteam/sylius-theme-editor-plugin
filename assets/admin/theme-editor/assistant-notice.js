import { h } from './dom.js';

/** Says that an assistant changed the draft, for as long as that can be undone. */
export function renderAssistantNotice(editor) {
    const { notice } = editor.els;
    const assistant = editor.state?.assistant ?? null;
    notice.hidden = null === assistant;
    if (null === assistant) {
        notice.replaceChildren();

        return;
    }
    // Drawn again only when it says something else: a confirmation that is waiting has to stay.
    const version = JSON.stringify(assistant);
    if (notice.firstChild && version === notice.dataset.version) {
        return;
    }
    notice.dataset.version = version;

    const button = h('button', {
        type: 'button',
        class: 'btn btn-sm',
        onclick: ({ detail }) => {
            // The rest of a double click must not confirm what nobody has read.
            if (detail > 1 || editor.root.inert) {
                return;
            }
            // What is not saved yet was changed after the assistant too.
            const { saver, state } = editor;
            if ('1' !== button.dataset.armed && (state.assistant.editedSince || saver.dirty || saver.sending)) {
                button.dataset.armed = '1';
                button.classList.add('btn-danger');
                button.textContent = editor.t('assistant_undo_confirm');

                return;
            }
            editor.undoAssistant();
        },
    }, editor.t('assistant_undo'));
    notice.replaceChildren(h('span', {}, editor.t('assistant_changed')), button);
}
