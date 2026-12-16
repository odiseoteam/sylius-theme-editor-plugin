// The desktop preview never renders narrower than this: it is scaled down to fit instead.
const DESKTOP_MIN_WIDTH = 1200;

/** The iframe with the shop: its size, and the messages it exchanges with the editor. */
export class PreviewFrame {
    constructor({ frame, wrap, onMessage, onScale, signal }) {
        this.frame = frame;
        this.wrap = wrap;
        this.onScale = onScale;
        this.device = 'desktop';
        this.scale = 1;

        window.addEventListener('message', (event) => {
            if (event.origin === window.location.origin && event.source === frame.contentWindow && event.data) {
                onMessage(event.data);
            }
        }, { signal });

        const observer = new ResizeObserver(() => this.fit());
        observer.observe(wrap);
        signal.addEventListener('abort', () => observer.disconnect());
    }

    load(url) {
        this.frame.src = url;
    }

    post(message) {
        this.frame.contentWindow?.postMessage(message, window.location.origin);
    }

    setDevice(device) {
        this.device = device;
        this.wrap.classList.toggle('is-mobile', 'mobile' === device);
    }

    /** Full size when the stage is wide enough, scaled down otherwise. */
    fit() {
        const { clientWidth: width, clientHeight: height } = this.wrap;
        const scale = 'mobile' === this.device ? 1 : Math.min(1, width / DESKTOP_MIN_WIDTH);
        this.frame.style.width = `${width / scale}px`;
        this.frame.style.height = `${height / scale}px`;
        this.frame.style.transform = 1 === scale ? '' : `scale(${scale})`;
        if (scale !== this.scale) {
            this.scale = scale;
            this.onScale();
        }
    }
}
