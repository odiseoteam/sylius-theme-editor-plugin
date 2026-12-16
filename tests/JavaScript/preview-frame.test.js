import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PreviewFrame } from '../../assets/admin/theme-editor/preview-frame.js';

describe('preview frame', () => {
    let frame;
    let wrap;
    let lifetime;
    let onSilence;

    const create = () => new PreviewFrame({ frame, wrap, onMessage: () => {}, onScale: () => {}, onSilence, signal: lifetime.signal });
    const ready = () => window.dispatchEvent(new MessageEvent('message', { origin: window.location.origin, source: frame.contentWindow, data: { type: 'te:ready' } }));

    beforeEach(() => {
        vi.useFakeTimers();
        vi.stubGlobal('ResizeObserver', class { observe() {} disconnect() {} });
        document.body.innerHTML = '<div><iframe></iframe></div>';
        wrap = document.body.firstChild;
        frame = wrap.firstChild;
        lifetime = new AbortController();
        onSilence = vi.fn();
    });

    afterEach(() => {
        lifetime.abort();
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('tells when the page loads and never answers', () => {
        create().load('about:blank#preview');
        frame.dispatchEvent(new Event('load'));
        vi.advanceTimersByTime(9000);
        expect(onSilence).not.toHaveBeenCalled();

        vi.advanceTimersByTime(2000);
        expect(onSilence).toHaveBeenCalledTimes(1);
    });

    it('says nothing when the page answers', () => {
        create().load('about:blank#preview');
        ready();
        frame.dispatchEvent(new Event('load'));
        vi.advanceTimersByTime(20000);

        expect(onSilence).not.toHaveBeenCalled();
    });
});
