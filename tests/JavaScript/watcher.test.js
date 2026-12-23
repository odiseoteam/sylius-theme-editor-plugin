import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { SessionExpiredError } from '../../assets/admin/theme-editor/api.js';
import { DraftWatcher } from '../../assets/admin/theme-editor/watcher.js';

describe('draft watcher', () => {
    let lifetime;
    let moment;
    const visibility = vi.spyOn(document, 'visibilityState', 'get');
    const watch = (ask) => {
        const watcher = { ask: vi.fn(ask), onAnswer: vi.fn(), onSessionExpired: vi.fn(), onSessionBack: vi.fn() };
        new DraftWatcher({ ...watcher, moment: () => moment, interval: 1000, signal: lifetime.signal });

        return watcher;
    };

    beforeEach(() => {
        vi.useFakeTimers();
        visibility.mockReturnValue('visible');
        lifetime = new AbortController();
        moment = 1;
    });
    afterEach(() => {
        lifetime.abort();
        vi.useRealTimers();
    });

    it('asks every now and then', async () => {
        const { ask, onAnswer } = watch(async () => 'answer');
        await vi.advanceTimersByTimeAsync(2500);

        expect(ask).toHaveBeenCalledTimes(2);
        expect(onAnswer).toHaveBeenCalledWith('answer');
    });

    it('asks nothing in a hidden tab, or while something is being changed', async () => {
        const { ask } = watch(async () => 'answer');
        visibility.mockReturnValue('hidden');
        await vi.advanceTimersByTimeAsync(1000);
        visibility.mockReturnValue('visible');
        moment = null;
        await vi.advanceTimersByTimeAsync(1000);

        expect(ask).not.toHaveBeenCalled();
    });

    it.each([null, 2])('forgets the answer when what is on screen is another thing by then', async (later) => {
        let finish;
        const { onAnswer } = watch(() => new Promise((resolve) => { finish = resolve; }));
        await vi.advanceTimersByTimeAsync(1000);
        moment = later;
        finish('old');
        await vi.advanceTimersByTimeAsync(0);

        expect(onAnswer).not.toHaveBeenCalled();
    });

    it('asks once at a time', async () => {
        const { ask } = watch(() => new Promise(() => {}));
        await vi.advanceTimersByTimeAsync(5000);

        expect(ask).toHaveBeenCalledTimes(1);
    });

    it('tries again after a failure, without a word', async () => {
        const { ask, onAnswer, onSessionExpired } = watch(vi.fn().mockRejectedValueOnce(new Error('offline')).mockResolvedValue('answer'));
        await vi.advanceTimersByTimeAsync(2000);

        expect(ask).toHaveBeenCalledTimes(2);
        expect(onAnswer).toHaveBeenCalledTimes(1);
        expect(onSessionExpired).not.toHaveBeenCalled();
    });

    it('says once that the session ended, and goes on when it is back', async () => {
        const expired = new SessionExpiredError();
        const { ask, onAnswer, onSessionExpired, onSessionBack } = watch(vi.fn().mockRejectedValueOnce(expired).mockRejectedValueOnce(expired).mockResolvedValue('answer'));
        await vi.advanceTimersByTimeAsync(2000);
        expect(onSessionExpired).toHaveBeenCalledTimes(1);
        expect(onSessionBack).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(2000);
        expect(ask).toHaveBeenCalledTimes(4);
        expect(onSessionBack).toHaveBeenCalledTimes(1);
        expect(onAnswer).toHaveBeenCalledTimes(2);
    });

    it('stops with the editor', async () => {
        const { ask } = watch(async () => 'answer');
        lifetime.abort();
        await vi.advanceTimersByTimeAsync(5000);

        expect(ask).not.toHaveBeenCalled();
    });
});
