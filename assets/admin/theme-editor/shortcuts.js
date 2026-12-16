import { openDialog } from './dialog.js';
import { h } from './dom.js';

const LIST = [
    ['undo', 'Ctrl Z'], ['shortcut_hide_show', 'Ctrl Shift H'],
    ['redo', 'Ctrl Y'], ['remove', 'Shift ⌫'],
    ['save', 'Ctrl S'], ['shortcut_select_previous', 'Shift ↑'],
    ['shortcut_duplicate', 'Ctrl D'], ['shortcut_select_next', 'Shift ↓'],
    ['shortcut_copy', 'Ctrl C'], ['shortcut_paste', 'Ctrl V'],
    ['shortcut_close', 'Esc'],
];

export const openShortcuts = (editor) => openDialog(editor, editor.t('shortcuts'), [
    h('div', { class: 'te-dialog-body' }, ...LIST.map(([label, keys]) => h('div', { class: 'te-shortcut' },
        editor.t(label),
        h('span', {}, ...keys.split(' ').map((key) => h('kbd', { class: 'ms-1' }, key))),
    ))),
]);

/** Runs the action of a key combination. True when it was one, so the browser's own is prevented. */
export function runShortcut(editor, key, { ctrl = false, shift = false, typing = false } = {}) {
    const { selected } = editor.ui;

    if (ctrl && 's' === key) {
        editor.publish();
    } else if ('escape' === key) {
        editor.dismiss();

        return false;
    } else if (ctrl && shift && 'h' === key && selected) {
        editor.toggleVisible(selected);
    } else if (typing) {
        return false;
    } else if (ctrl && ('y' === key || ('z' === key && shift))) {
        editor.redo();
    } else if (ctrl && 'z' === key) {
        editor.undo();
    } else if (ctrl && 'd' === key && selected) {
        editor.duplicate(selected);
    } else if (ctrl && 'c' === key && selected && '' === String(window.getSelection())) {
        editor.copy(selected);
    } else if (ctrl && 'v' === key && editor.canPaste(selected)) {
        editor.paste(selected);
    } else if (shift && 'backspace' === key && selected) {
        editor.remove(selected);
    } else if (shift && ('arrowup' === key || 'arrowdown' === key)) {
        editor.selectSibling('arrowup' === key ? -1 : 1);
    } else {
        return false;
    }

    return true;
}
