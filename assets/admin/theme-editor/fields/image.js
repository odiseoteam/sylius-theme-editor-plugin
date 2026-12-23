import { openDialog } from '../dialog.js';
import { SessionExpiredError } from '../api.js';
import { h } from '../dom.js';

const URL_PATTERN = /^(https?:\/\/|\/)/i;
const ACCEPT = 'image/jpeg,image/png,image/webp,image/gif,image/avif,image/svg+xml';

const MB = 1024 * 1024;
const readable = (bytes) => (bytes >= MB ? `${Math.round((bytes / MB) * 10) / 10} MB` : `${Math.round(bytes / 1024)} KB`);

/** What to tell the merchant about a file of that size: before sending it (no error), or after it failed. */
export function uploadProblem({ t, config }, error, size) {
    const limit = config.mediaMaxSize;
    const tell = (key) => t(key).replace('{limit}', readable(limit));
    if (size > limit) {
        return tell('image_too_large');
    }
    if (!error) {
        return null;
    }

    // Too large for the server but under the limit: something before PHP has a lower one.
    return tell({ 400: 'image_invalid', 413: 'image_server_limit' }[error.status] ?? 'image_upload_failed');
}

export function image(context) {
    const { editor } = context;
    const { t, icon } = editor;
    const box = h('div', { class: 'te-image' });
    const change = (value) => {
        context.set(value);
        paint();
    };
    const pick = () => openLibrary(editor, context.value, change);
    const inheritedImage = (src) => [
        h('button', { type: 'button', class: 'te-image-thumb is-inherited', title: t('change'), onclick: pick }, h('img', { src, alt: '' })),
        h('div', { class: 'te-hint' }, context.inherited),
        h('div', { class: 'te-image-actions' }, h('button', { type: 'button', class: 'btn btn-sm', onclick: pick }, t('change'))),
    ];
    const paint = () => {
        const { value } = context;
        if (!value && context.inherited && context.placeholder) {
            box.replaceChildren(...inheritedImage(context.placeholder));

            return;
        }
        box.replaceChildren(...(value
            ? [
                h('button', { type: 'button', class: 'te-image-thumb', title: t('change'), onclick: pick }, h('img', { src: value, alt: '' })),
                h('div', { class: 'te-image-actions' },
                    h('button', { type: 'button', class: 'btn btn-sm', onclick: pick }, t('change')),
                    h('button', { type: 'button', class: 'btn btn-sm', onclick: () => change(undefined) }, t('image_remove')),
                ),
            ]
            : [h('button', { type: 'button', class: 'te-image-thumb is-empty', html: icon('tabler:photo'), onclick: pick }, h('span', {}, t('image_select')))]));
    };
    paint();

    return box;
}

/** The uploaded images, with upload and the option of pasting a URL. */
function openLibrary(editor, current, onPick) {
    const { t, icon, api } = editor;
    let items = [];
    let selected = current ?? null;
    const grid = h('div', { class: 'te-media-grid' });
    const search = h('input', { class: 'form-control', type: 'search', placeholder: t('image_search'), 'aria-label': t('image_search') });
    const url = h('input', { class: 'form-control', type: 'text', placeholder: t('image_url'), 'aria-label': t('image_url') });
    const message = h('p', { class: 'te-empty', role: 'status' });
    const file = h('input', { type: 'file', accept: ACCEPT, hidden: true });
    const done = h('button', { type: 'button', class: 'btn btn-primary btn-sm' }, t('done'));

    const typed = () => (URL_PATTERN.test(url.value.trim()) ? url.value.trim() : null);
    const paint = () => {
        const query = search.value.trim().toLowerCase();
        const matches = items.filter((item) => item.name.toLowerCase().includes(query));
        grid.replaceChildren(...matches.map((item) => h('button', { type: 'button', class: `te-media-item${item.url === selected ? ' is-selected' : ''}`, title: item.name, 'data-url': item.url }, h('img', { src: item.url, alt: item.name, loading: 'lazy' }))));
        message.textContent = matches.length > 0 ? '' : t('' === query ? 'image_empty' : 'no_results');
        done.disabled = !selected && !typed();
    };
    const pick = () => {
        const value = typed() ?? selected;
        if (value) {
            close();
            onPick(value);
        }
    };
    const upload = async () => {
        const [chosen] = file.files;
        if (!chosen) {
            return;
        }
        const tooLarge = uploadProblem(editor, null, chosen.size);
        if (tooLarge) {
            message.textContent = tooLarge;
            file.value = '';

            return;
        }
        message.textContent = t('image_uploading');
        try {
            const item = await api.upload(chosen);
            items = [item, ...items.filter((other) => other.url !== item.url)];
            selected = item.url;
            paint();
        } catch (error) {
            if (error instanceof SessionExpiredError) {
                editor.report(error);
            } else {
                console.error(error);
            }
            message.textContent = uploadProblem(editor, error, chosen.size);
        }
        file.value = '';
    };

    grid.addEventListener('click', (event) => {
        const item = event.target.closest('.te-media-item');
        if (item) {
            selected = item.dataset.url;
            url.value = '';
            paint();
        }
    });
    grid.addEventListener('dblclick', pick);
    search.addEventListener('input', paint);
    url.addEventListener('input', paint);
    done.addEventListener('click', pick);
    file.addEventListener('change', upload);

    const close = openDialog(editor, t('image_library'), [
        h('div', { class: 'te-media-bar' }, search, h('button', { type: 'button', class: 'btn btn-sm', html: icon('tabler:upload'), onclick: () => file.click() }, h('span', {}, t('image_upload'))), file),
        h('div', { class: 'te-media-body' }, grid, message),
        h('div', { class: 'te-media-foot' }, url, h('button', { type: 'button', class: 'btn btn-sm', onclick: () => close() }, t('cancel')), done),
    ], { className: 'te-dialog--wide' });
    paint();
    search.focus();
    api.media().then((found) => {
        items = found;
        paint();
    }, (error) => editor.report(error));
}
