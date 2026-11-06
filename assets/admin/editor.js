// Editor screen: section list and form on the left, the shop preview in an iframe on the right.
const root = document.querySelector('[data-theme-editor]');
const config = JSON.parse(root.dataset.themeEditor);
const $ = (selector) => root.querySelector(selector);
const origin = window.location.origin;

const listEl = $('[data-te-sections]');
const formEl = $('[data-te-form]');
const statusEl = $('[data-te-status]');
const addTypeEl = $('[data-te-add-type]');
const frame = $('[data-te-frame]');
const frameWrap = $('[data-te-frame-wrap]');
const publishButton = $('[data-te-publish]');
const discardButton = $('[data-te-discard]');

const SAVE_DELAY = 350;

let state = null;
let selectedId = null;
let saveTimer = null;
let dirty = false;
let pending = Promise.resolve();
let dragId = null;

const icon = (name) => root.querySelector(`template[data-te-icon="${name}"]`).innerHTML;
const indexOf = (id) => state.sections.findIndex((section) => section.id === id);
const setStatus = (text) => { statusEl.textContent = text; };
const post = (message) => frame.contentWindow?.postMessage(message, origin);

const displayLabel = (section) => (
    'custom' === section.kind && section.values.title ? `${section.label}: ${section.values.title}` : section.label
);

async function request(url, method, body) {
    const response = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': config.csrf },
        body: undefined === body ? undefined : JSON.stringify(body),
    });
    if (!response.ok) {
        throw new Error(`${method} ${url} answered ${response.status}`);
    }

    return response.json();
}

async function load() {
    setStatus('Cargando…');
    const response = await fetch(config.state, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        setStatus('No se pudo cargar la página');

        return;
    }
    state = await response.json();
    if (-1 === indexOf(selectedId)) {
        selectedId = null;
    }
    addTypeEl.replaceChildren(...Object.entries(state.sectionTypes).map(([code, type]) => new Option(type.label, code)));
    render();
    frame.src = state.previewUrl;
}

function render() {
    renderList();
    renderForm();
    renderStatus();
}

function renderStatus() {
    setStatus(state.hasDraft ? 'Borrador sin publicar' : 'Todo publicado');
    publishButton.disabled = !state.hasDraft;
    discardButton.disabled = !state.hasDraft;
}

function renderList() {
    listEl.replaceChildren(...state.sections.map((section, index) => {
        const item = document.createElement('li');
        item.className = 'te-section';
        item.classList.toggle('is-selected', section.id === selectedId);
        item.classList.toggle('is-hidden', !section.visible);
        item.draggable = true;
        item.dataset.id = section.id;
        item.innerHTML = `
            <span class="te-drag" aria-hidden="true">${icon('grip')}</span>
            <span class="te-section-label"></span>
            <span class="badge te-section-badge"></span>
            <button type="button" class="te-icon-btn" data-action="up" title="Subir" aria-label="Subir">${icon('up')}</button>
            <button type="button" class="te-icon-btn" data-action="down" title="Bajar" aria-label="Bajar">${icon('down')}</button>
            <button type="button" class="te-icon-btn" data-action="toggle"></button>
            ${'custom' === section.kind ? `<button type="button" class="te-icon-btn" data-action="remove" title="Eliminar" aria-label="Eliminar">${icon('trash')}</button>` : ''}`;
        item.querySelector('.te-section-label').textContent = displayLabel(section);

        const badge = item.querySelector('.te-section-badge');
        badge.textContent = 'custom' === section.kind ? 'Nueva' : 'Sylius';
        badge.classList.add('custom' === section.kind ? 'bg-green-lt' : 'bg-secondary-lt');

        const toggle = item.querySelector('[data-action="toggle"]');
        toggle.innerHTML = icon(section.visible ? 'eye' : 'eye-off');
        toggle.title = toggle.ariaLabel = section.visible ? 'Ocultar' : 'Mostrar';

        item.querySelector('[data-action="up"]').disabled = 0 === index;
        item.querySelector('[data-action="down"]').disabled = index === state.sections.length - 1;

        return item;
    }));
}

function renderForm() {
    const section = state.sections[indexOf(selectedId)];
    formEl.replaceChildren();
    if (!section) {
        formEl.append(paragraph('Elegí una sección en la lista o en el preview para editarla.'));

        return;
    }

    const title = document.createElement('h3');
    title.textContent = section.label;
    formEl.append(title);

    if (0 === section.fields.length) {
        formEl.append(paragraph('Esta sección no tiene ajustes: podés moverla u ocultarla.'));

        return;
    }

    for (const field of section.fields) {
        formEl.append(fieldControl(section, field));
    }
}

function fieldControl(section, field) {
    const wrapper = document.createElement('div');
    wrapper.className = 'mb-3';

    const label = document.createElement('label');
    label.className = 'form-label';
    label.htmlFor = `te-field-${field.name}`;
    label.textContent = field.label;

    const input = document.createElement('textarea' === field.type ? 'textarea' : 'input');
    input.id = label.htmlFor;
    input.className = 'color' === field.type ? 'form-control form-control-color' : 'form-control';
    if ('textarea' === field.type) {
        input.rows = 4;
    } else {
        input.type = { number: 'number', color: 'color' }[field.type] ?? 'text';
    }
    if (undefined !== field.min) {
        input.min = field.min;
    }
    if (undefined !== field.max) {
        input.max = field.max;
    }

    const fallback = section.defaults[field.name];
    const hasFallback = undefined !== fallback && null !== fallback && 'color' !== field.type;
    input.value = section.values[field.name] ?? ('color' === field.type ? '#ffffff' : '');
    if (hasFallback) {
        input.placeholder = String(fallback);
    }

    input.addEventListener('input', () => {
        if ('' === input.value) {
            delete section.values[field.name];
        } else {
            section.values[field.name] = 'number' === field.type ? Number(input.value) : input.value;
        }
        if ('title' === field.name) {
            renderList();
        }
        scheduleSave();
    });

    wrapper.append(label, input);
    if (hasFallback) {
        const hint = document.createElement('div');
        hint.className = 'form-hint';
        hint.textContent = 'Vacío: usa el valor original de Sylius.';
        wrapper.append(hint);
    }

    return wrapper;
}

function paragraph(text) {
    const element = document.createElement('p');
    element.className = 'te-empty';
    element.textContent = text;

    return element;
}

function select(id, fromPreview = false) {
    selectedId = id;
    renderList();
    renderForm();
    if (fromPreview) {
        listEl.querySelector(`[data-id="${CSS.escape(id)}"]`)?.scrollIntoView({ block: 'nearest' });
    } else {
        post({ type: 'te:select', id, scroll: true });
    }
}

function move(from, to) {
    if (to < 0 || to >= state.sections.length || from === to) {
        return;
    }
    const [section] = state.sections.splice(from, 1);
    state.sections.splice(to, 0, section);
    renderList();
    scheduleSave();
}

function scheduleSave() {
    dirty = true;
    setStatus('Guardando…');
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => { pending = pending.then(save, save); }, SAVE_DELAY);
}

async function flush() {
    clearTimeout(saveTimer);
    if (dirty) {
        pending = pending.then(save, save);
    }
    await pending;
}

async function save() {
    dirty = false;
    try {
        const sections = state.sections.map(({ id, type, visible, values }) => ({ id, type, visible, values }));
        await request(config.draft, 'PUT', { sections });
        state.hasDraft = true;
        renderStatus();
        setStatus('Borrador guardado');
        await refreshPreview();
    } catch (error) {
        console.error(error);
        setStatus('No se pudo guardar');
    }
}

// Swaps only the edited hook inside the iframe; falls back to a full reload.
async function refreshPreview() {
    const response = await fetch(state.hookUrl);
    if (!response.ok) {
        frame.contentWindow?.location.reload();

        return;
    }
    post({ type: 'te:replace-hook', hook: state.page.hook, html: await response.text() });
}

listEl.addEventListener('click', (event) => {
    const item = event.target.closest('.te-section');
    if (!item) {
        return;
    }
    const index = indexOf(item.dataset.id);
    const action = event.target.closest('[data-action]')?.dataset.action;

    if ('up' === action || 'down' === action) {
        move(index, 'up' === action ? index - 1 : index + 1);
    } else if ('toggle' === action) {
        state.sections[index].visible = !state.sections[index].visible;
        renderList();
        scheduleSave();
    } else if ('remove' === action) {
        state.sections.splice(index, 1);
        if (selectedId === item.dataset.id) {
            selectedId = null;
        }
        render();
        scheduleSave();
    } else {
        select(item.dataset.id);
    }
});

listEl.addEventListener('dragstart', (event) => {
    const item = event.target.closest('.te-section');
    dragId = item?.dataset.id ?? null;
    item?.classList.add('is-dragging');
    event.dataTransfer.effectAllowed = 'move';
});
listEl.addEventListener('dragover', (event) => {
    if (null !== dragId) {
        event.preventDefault();
    }
});
listEl.addEventListener('drop', (event) => {
    event.preventDefault();
    const target = event.target.closest('.te-section');
    if (null !== dragId && target) {
        move(indexOf(dragId), indexOf(target.dataset.id));
    }
});
listEl.addEventListener('dragend', () => {
    dragId = null;
    renderList();
});

$('[data-te-add]').addEventListener('click', () => {
    const type = addTypeEl.value;
    const definition = state.sectionTypes[type];
    if (!definition) {
        return;
    }
    const section = {
        id: `custom_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`,
        kind: 'custom',
        type,
        label: definition.label,
        visible: true,
        fields: definition.fields,
        values: { ...definition.defaults },
        defaults: {},
    };
    state.sections.splice(selectedId ? indexOf(selectedId) + 1 : 0, 0, section);
    selectedId = section.id;
    render();
    scheduleSave();
});

publishButton.addEventListener('click', async () => {
    await flush();
    setStatus('Publicando…');
    try {
        await request(config.publish, 'POST');
        state.hasDraft = false;
        renderStatus();
        setStatus('Publicado');
    } catch (error) {
        console.error(error);
        setStatus('No se pudo publicar');
    }
});

discardButton.addEventListener('click', async () => {
    if (!window.confirm('¿Descartar los cambios sin publicar?')) {
        return;
    }
    clearTimeout(saveTimer);
    dirty = false;
    await pending;
    await request(config.discard, 'POST');
    await load();
});

$('[data-te-page-select]').addEventListener('change', (event) => {
    window.location.href = event.target.value;
});

root.querySelectorAll('[data-te-device]').forEach((button) => {
    button.addEventListener('click', () => {
        root.querySelectorAll('[data-te-device]').forEach((other) => other.classList.toggle('active', other === button));
        frameWrap.classList.toggle('is-mobile', 'mobile' === button.dataset.teDevice);
        if (selectedId) {
            // The page reflows at the new width: bring the selected section back into view.
            setTimeout(() => post({ type: 'te:select', id: selectedId, scroll: true }), 250);
        }
    });
});

window.addEventListener('message', (event) => {
    if (event.origin !== origin || event.source !== frame.contentWindow || !event.data) {
        return;
    }
    const { type } = event.data;
    if ('te:ready' === type || 'te:replaced' === type) {
        post({ type: 'te:labels', labels: Object.fromEntries(state.sections.map((section) => [section.id, displayLabel(section)])) });
    }
    if ('te:ready' === type && selectedId) {
        post({ type: 'te:select', id: selectedId, scroll: true });
    }
    if ('te:select' === type) {
        select(event.data.id, true);
    }
});

load();
