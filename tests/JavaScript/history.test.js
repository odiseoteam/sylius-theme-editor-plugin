import { describe, expect, it } from 'vitest';
import { History } from '../../assets/admin/theme-editor/history.js';

describe('history', () => {
    it('goes back and forward', () => {
        const history = new History('a');
        history.push('b');

        expect(history.undo()).toBe('a');
        expect(history.canUndo).toBe(false);
        expect(history.undo()).toBeNull();
        expect(history.redo()).toBe('b');
        expect(history.canRedo).toBe(false);
    });

    it('changes with the same tag within a second are one step', () => {
        const history = new History('');
        history.push('T', 'title', 1000);
        history.push('Ti', 'title', 1500);
        history.push('Tit', 'title', 4000);

        expect(history.undo()).toBe('Ti');
        expect(history.undo()).toBe('');
    });

    it('a new change after undo drops the redo steps', () => {
        const history = new History('a');
        history.push('b');
        history.undo();
        history.push('c');

        expect(history.canRedo).toBe(false);
        expect(history.undo()).toBe('a');
    });

    it('a change made right after undo is a step of its own', () => {
        const history = new History('a');
        history.push('b', 'title', 1000);
        history.push('c', 'size', 1100);
        history.undo();
        history.push('d', 'title', 1200);

        expect(history.undo()).toBe('b');
    });
});
