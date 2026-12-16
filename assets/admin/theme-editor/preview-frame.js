// The desktop preview never renders narrower than this: it is scaled down to fit instead.
const DESKTOP_MIN_WIDTH = 1200;
// How long a loaded page may take to answer before something is wrong with its scripts.
const ANSWER_TIMEOUT = 10000;

/** The iframe with the shop: its size, and the messages it exchanges with the editor. */
export class PreviewFrame {
    #answered = true;
    #timer = null;

    /** @param onSilence called when a page loads but its controller never answers */
    constructor({ frame, wrap, onMessage, onScale, onSilence, signal }) {
        this.frame = frame;
        this.wrap = wrap;
        this.onScale = onScale;
        this.device = 'desktop';
        this.scale = 1;

        window.addEventListener('message', (event) => {
            if (event.origin === window.location.origin && event.source === frame.contentWindow && event.data) {
                this.#answered = true;
                onMessage(event.data);
            }
        }, { signal });

        frame.addEventListener('load', () => {
            clearTimeout(this.#timer);
            this.#timer = setTimeout(() => this.#answered || onSilence(), ANSWER_TIMEOUT);
        }, { signal });

        const observer = new ResizeObserver(() => this.fit());
        observer.observe(wrap);
        signal.addEventListener('abort', () => {
            clearTimeout(this.#timer);
            observer.disconnect();
        });
    }

    load(url) {
        this.#answered = false;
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
