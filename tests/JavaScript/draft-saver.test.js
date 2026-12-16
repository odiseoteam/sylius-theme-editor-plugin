import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DraftSaver } from '../../assets/admin/theme-editor/draft-saver.js';

describe('draft saver', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    const create = (send) => new DraftSaver({ send, onStatus: () => {}, onSaved: () => {}, onError: () => {}, delay: 300 });

    it('several quick changes are sent once, with the union of their hooks', async () => {
        const send = vi.fn().mockResolvedValue();
        const saver = create(send);

        saver.change(['page']);
        await vi.advanceTimersByTimeAsync(200);
        saver.change(['header', 'page']);
        await vi.advanceTimersByTimeAsync(300);

        expect(send).toHaveBeenCalledTimes(1);
        expect(send).toHaveBeenCalledWith(['page', 'header']);
        expect(saver.dirty).toBe(false);
    });

    it('a change made while a save is running is sent after it', async () => {
        let finish;
        const send = vi.fn().mockImplementationOnce(() => new Promise((resolve) => { finish = resolve; })).mockResolvedValue();
        const saver = create(send);

        saver.change(['page']);
        await vi.advanceTimersByTimeAsync(300);
        saver.change(['header']);
        await vi.advanceTimersByTimeAsync(300);
        expect(send).toHaveBeenCalledTimes(1);

        finish();
        await vi.advanceTimersByTimeAsync(0);
        expect(send).toHaveBeenCalledTimes(2);
        expect(send).toHaveBeenLastCalledWith(['header']);
    });

    it('a failed save keeps the hooks for the next attempt', async () => {
        const send = vi.fn().mockRejectedValueOnce(new Error('offline')).mockResolvedValue();
        const saver = create(send);

        saver.change(['page']);
        expect(await saver.flush()).toBe(false);
        expect(saver.dirty).toBe(true);

        expect(await saver.flush()).toBe(true);
        expect(send).toHaveBeenLastCalledWith(['page']);
    });

    it('forgetting the changes sends nothing', async () => {
        const send = vi.fn().mockResolvedValue();
        const saver = create(send);

        saver.change(['page']);
        saver.reset();
        await vi.advanceTimersByTimeAsync(300);

        expect(send).not.toHaveBeenCalled();
    });

    it('a conflict stops saving until it is resolved', async () => {
        const send = vi.fn().mockRejectedValueOnce(new Error('conflict')).mockResolvedValue();
        const saver = new DraftSaver({ send, onStatus: () => {}, onSaved: () => {}, onError: () => saver.pause(), delay: 300 });

        saver.change(['page']);
        await vi.advanceTimersByTimeAsync(300);
        saver.change(['header']);
        await vi.advanceTimersByTimeAsync(300);
        expect(await saver.flush()).toBe(false);
        expect(send).toHaveBeenCalledTimes(1);

        expect(await saver.resume()).toBe(true);
        expect(send).toHaveBeenLastCalledWith(['page', 'header']);
    });
});
