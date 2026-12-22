import { describe, expect, it } from 'vitest';
import { segmented } from '../../assets/admin/theme-editor/fields/basic.js';

function control(initial) {
    let value = initial;
    let changes = 0;
    const element = segmented({
        field: { name: 'alignment', label: 'Alignment', options: { left: 'Left', center: 'Center', right: 'Right' } },
        get current() {
            return value;
        },
        set(next) {
            value = next;
            changes += 1;
        },
    });
    document.body.replaceChildren(element);

    return { element, read: () => value, changes: () => changes };
}

const option = (element, value) => element.querySelector(`[data-value="${value}"]`);
const press = (element, key, modifiers = {}) => {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...modifiers });
    element.dispatchEvent(event);

    return event;
};

describe('segmented field', () => {
    it('picks an option with a click', () => {
        const { element, read } = control('left');

        option(element, 'right').click();

        expect(read()).toBe('right');
        expect(option(element, 'right').getAttribute('aria-checked')).toBe('true');
        expect(option(element, 'right').classList.contains('is-active')).toBe(true);
        expect(option(element, 'left').getAttribute('aria-checked')).toBe('false');
    });

    it.each([
        ['ArrowRight', 'left', 'center'],
        ['ArrowDown', 'left', 'center'],
        ['ArrowRight', 'right', 'left'],
        ['ArrowLeft', 'right', 'center'],
        ['ArrowUp', 'left', 'right'],
        ['Home', 'right', 'left'],
        ['End', 'left', 'right'],
    ])('%s on %s picks %s and moves the focus to it', (key, from, to) => {
        const { element, read } = control(from);
        option(element, from).focus();

        const event = press(option(element, from), key);

        expect(read()).toBe(to);
        expect(document.activeElement).toBe(option(element, to));
        expect(event.defaultPrevented).toBe(true);
    });

    it('is one stop of the tab key: the picked option', () => {
        const { element } = control('center');
        const stops = () => [...element.querySelectorAll('[tabindex="0"]')].map((button) => button.dataset.value);
        expect(stops()).toEqual(['center']);

        press(option(element, 'center'), 'ArrowRight');
        expect(stops()).toEqual(['right']);

        expect(control(undefined).element.querySelector('[tabindex="0"]').dataset.value).toBe('left');
    });

    it('can be reached when what is stored is not an option anymore', () => {
        expect(control('gone').element.querySelectorAll('[tabindex="0"]')).toHaveLength(1);
    });

    it.each(['shiftKey', 'ctrlKey', 'altKey', 'metaKey'])('leaves the arrows with %s to the editor', (modifier) => {
        const { element, read } = control('left');

        const event = press(option(element, 'left'), 'ArrowDown', { [modifier]: true });

        expect(read()).toBe('left');
        expect(event.defaultPrevented).toBe(false);
    });

    it('changes nothing when the option is the one already shown', () => {
        for (const initial of ['left', undefined]) {
            const { element, read, changes } = control(initial);

            option(element, 'left').click();
            press(option(element, 'left'), 'Home');

            expect(changes()).toBe(0);
            expect(read()).toBe(initial);
        }
    });

    it('ignores any other key', () => {
        const { element, read } = control('left');

        expect(press(option(element, 'left'), 'a').defaultPrevented).toBe(false);
        expect(read()).toBe('left');
    });
});
