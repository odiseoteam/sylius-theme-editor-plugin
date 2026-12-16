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

    it('saving now also saves what changes meanwhile', async () => {
        let finish;
        const send = vi.fn().mockImplementationOnce(() => new Promise((resolve) => { finish = resolve; })).mockResolvedValue();
        const saver = create(send);

        saver.change(['page']);
        const flushed = saver.flush();
        await vi.advanceTimersByTimeAsync(0);
        saver.change(['header']);
        finish();

        expect(await flushed).toBe(true);
        expect(send).toHaveBeenLastCalledWith(['header']);
    });

    it('a task runs once everything is saved, and the next save waits for it', async () => {
        const order = [];
        let finish;
        const saver = create(vi.fn().mockImplementation(async (hooks) => { order.push(...hooks); }));

        saver.change(['before']);
        const flushed = saver.flush(() => new Promise((resolve) => {
            order.push('task');
            finish = resolve;
        }));
        await vi.advanceTimersByTimeAsync(0);
        saver.change(['after']);
        await vi.advanceTimersByTimeAsync(300);
        expect(order).toEqual(['before', 'task']);

        finish();
        await flushed;
        await vi.advanceTimersByTimeAsync(0);
        expect(order).toEqual(['before', 'task', 'after']);
    });

    it('a task does not run when something could not be saved', async () => {
        const task = vi.fn();
        const saver = create(vi.fn().mockRejectedValue(new Error('offline')));

        saver.change(['page']);

        expect(await saver.flush(task)).toBe(false);
        expect(task).not.toHaveBeenCalled();
    });

    it('a task that fails does not stop the next saves', async () => {
        const send = vi.fn().mockResolvedValue();
        const saver = create(send);

        await expect(saver.flush(() => Promise.reject(new Error('offline')))).rejects.toThrow('offline');
        saver.change(['page']);

        expect(await saver.flush()).toBe(true);
        expect(send).toHaveBeenCalledTimes(1);
    });

    it.each([
        ['ends', (resolve) => resolve({})],
        ['fails', (_, reject) => reject(new Error('conflict'))],
    ])('a request that %s after its changes were forgotten changes nothing', async (_, settle) => {
        let end;
        const onSaved = vi.fn();
        const onError = vi.fn();
        const send = vi.fn().mockImplementation(() => new Promise((resolve, reject) => { end = () => settle(resolve, reject); }));
        const saver = new DraftSaver({ send, onStatus: () => {}, onSaved, onError, delay: 300 });

        saver.change(['page']);
        await vi.advanceTimersByTimeAsync(300);
        const reset = saver.reset();
        end();
        await reset;

        expect(saver.dirty).toBe(false);
        expect(onSaved).not.toHaveBeenCalled();
        expect(onError).not.toHaveBeenCalled();
    });
});
