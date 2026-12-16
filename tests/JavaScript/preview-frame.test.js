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

    it('switching to mobile applies even when the stage is narrower than a phone', () => {
        Object.defineProperty(wrap, 'clientWidth', { value: 300 });
        Object.defineProperty(wrap, 'clientHeight', { value: 600 });
        const preview = create();
        preview.fit();
        expect(frame.style.transform).toBe('scale(0.25)');

        preview.setDevice('mobile');

        expect(frame.style.transform).toBe('');
        expect(frame.style.width).toBe('300px');
    });

    it('a refresh uses the latest preview address', () => {
        const preview = create();
        preview.load('about:blank#old');
        const post = vi.spyOn(preview, 'post');

        preview.refresh(['page'], 'about:blank#new');

        expect(post).toHaveBeenCalledWith({ type: 'te:refresh', hooks: ['page'], url: 'about:blank#new' });
    });

    it('a refresh that fails reloads the frame with the latest address, not its own', () => {
        const preview = create();
        preview.load('about:blank#old');
        preview.refresh(['page'], 'about:blank#new');
        expect(frame.src).toBe('about:blank#old');

        window.dispatchEvent(new MessageEvent('message', { origin: window.location.origin, source: frame.contentWindow, data: { type: 'te:refresh-failed' } }));

        expect(frame.src).toBe('about:blank#new');
    });

    it('comes back when the shop takes the frame to another page', () => {
        const preview = create();
        preview.load('about:blank#preview');
        frame.dispatchEvent(new Event('load'));
        ready();
        const load = vi.spyOn(preview, 'load');

        // Adding to the cart redirects to it.
        frame.dispatchEvent(new Event('load'));
        expect(load).toHaveBeenCalledExactlyOnceWith('about:blank#preview');

        frame.dispatchEvent(new Event('load'));
        expect(load).toHaveBeenCalledTimes(1);
    });
});
