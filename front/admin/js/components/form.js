/**
 * Formulaire d'un élément de liste, dessiné à partir de la description de ses champs (envoyée par l'API, voir
 * App\Support\Admin\ListTypes). Types : text, textarea, url, email, icon, image, translated, repeater.
 *
 * buildForm() renvoie { element, collect(), showErrors(errors) } ; collect() donne { data, files } où files associe
 * le chemin d'un champ image (« slides.0.image_path ») au fichier choisi.
 */
import './rich.js';
import { el, escapeHtml, toast } from '../ui.js';
import { prepareImage, ImageError } from '../resize.js';

export const LANGUAGES = [
    { code: 'fr', label: 'Français' },
    { code: 'en', label: 'English' },
    { code: 'pl', label: 'Polski' },
    { code: 'it', label: 'Italiano' },
    { code: 'de', label: 'Deutsch' },
];

let uid = 0;
const nextId = () => `f${++uid}`;

/**
 * @param {Array<object>} fields
 * @param {object} values  valeurs actuelles (brouillon appliqué)
 * @param {object} media   chemin d'une image => son adresse
 */
export function buildForm(fields, values = {}, media = {}) {
    const element = el('<div class="schema-form"></div>');
    const controls = fields.map((field) => {
        const control = createField(field, values[field.name], media, field.name, values);
        element.append(control.el);
        return control;
    });

    return {
        element,
        collect() {
            const data = {};
            const files = new Map();
            controls.forEach((control) => {
                data[control.def.name] = control.get();
                control.files(control.def.name, files);
            });
            return { data, files };
        },
        showErrors(errors) {
            return showFieldErrors(element, errors);
        },
    };
}

/** Le FormData à envoyer à l'API : « data » en JSON, et les images sous files[slides][0][image_path]. */
export function toFormData({ data, files }) {
    const form = new FormData();
    form.append('data', JSON.stringify(data));
    for (const [path, file] of files) {
        form.append('files' + path.split('.').map((part) => `[${part}]`).join(''), file, file.name);
    }
    return form;
}

function createField(def, value, media, path, parentValues) {
    switch (def.type) {
        case 'translated': return translatedField(def, value, path);
        case 'image': return imageField(def, value, media, path, parentValues?.[def.original]);
        case 'repeater': return repeaterField(def, value, media, path);
        case 'icon': return iconField(def, value, path);
        default: return simpleField(def, value, path);
    }
}

function labelHtml(def) {
    return `<span>${escapeHtml(def.label)}${def.required ? ' <em class="required" title="Obligatoire">*</em>' : ''}</span>`;
}

function hintHtml(def) {
    return def.hint ? `<small class="field-hint">${escapeHtml(def.hint)}</small>` : '';
}

function textOrNull(input) {
    const text = input.value.trim();
    return text === '' ? null : text;
}

// ---------- Champs simples ----------

function simpleField(def, value, path) {
    const id = nextId();
    const multiline = def.type === 'textarea';
    const type = { url: 'url', email: 'email' }[def.type] || 'text';
    const placeholder = def.type === 'url' ? 'https://…' : '';
    const wrapper = el(`
        <div class="field" data-path="${escapeHtml(path)}">
            <label for="${id}">${labelHtml(def)}</label>
            ${multiline ? `<textarea id="${id}" rows="4"></textarea>` : `<input id="${id}" type="${type}" placeholder="${placeholder}" autocomplete="off">`}
            ${hintHtml(def)}
        </div>`);
    const input = wrapper.querySelector('input, textarea');
    input.value = value ?? '';
    if (def.max) input.maxLength = def.max;

    return {
        def, el: wrapper,
        get: () => textOrNull(input),
        files: () => {},
        setPath: (newPath) => { wrapper.dataset.path = newPath; },
    };
}

function iconField(def, value, path) {
    const id = nextId();
    const wrapper = el(`
        <div class="field" data-path="${escapeHtml(path)}">
            <label for="${id}">${labelHtml(def)}</label>
            <div class="icon-input">
                <span class="icon-preview"><i></i></span>
                <input id="${id}" type="text" placeholder="fas fa-mountain" autocomplete="off" spellcheck="false">
            </div>
            <small class="field-hint">Nom d'une icône Font Awesome, par exemple « fas fa-clock » (liste : fontawesome.com/v6/icons).</small>
        </div>`);
    const input = wrapper.querySelector('input');
    const preview = wrapper.querySelector('.icon-preview i');
    const update = () => { preview.className = /^(fas|far|fab) fa-[a-z0-9-]+$/.test(input.value.trim()) ? input.value.trim() : 'fas fa-question'; };
    input.value = value ?? '';
    input.addEventListener('input', update);
    update();

    return {
        def, el: wrapper,
        get: () => textOrNull(input),
        files: () => {},
        setPath: (newPath) => { wrapper.dataset.path = newPath; },
    };
}

// ---------- Texte en 5 langues ----------

function translatedField(def, value, path) {
    const values = value || {};
    const wrapper = el(`
        <div class="field translated" data-path="${escapeHtml(path)}">
            <div class="translated-head">
                ${labelHtml(def)}
                <div class="lang-tabs" role="tablist">
                    ${LANGUAGES.map((lang, i) => `<button type="button" class="lang-tab${i === 0 ? ' active' : ''}" data-lang="${lang.code}" title="${lang.label}">${lang.code}</button>`).join('')}
                </div>
            </div>
            ${LANGUAGES.map((lang, i) => (def.format && def.format !== 'plain'
                ? `<rich-text data-lang="${lang.code}" lang="${lang.code}" data-path="${escapeHtml(path)}.${lang.code}" data-links="${def.format === 'rich' ? 1 : 0}"${i ? ' hidden' : ''}></rich-text>`
                : def.multiline
                    ? `<textarea rows="4" data-lang="${lang.code}" data-path="${escapeHtml(path)}.${lang.code}"${i ? ' hidden' : ''}></textarea>`
                    : `<input type="text" data-lang="${lang.code}" data-path="${escapeHtml(path)}.${lang.code}"${i ? ' hidden' : ''} autocomplete="off">`)).join('')}
            ${hintHtml(def)}
        </div>`);
    const inputs = [...wrapper.querySelectorAll('[data-lang]:not(.lang-tab)')];
    const tabs = [...wrapper.querySelectorAll('.lang-tab')];
    inputs.forEach((input) => {
        input.value = values[input.dataset.lang] ?? '';
        if (def.max) input.maxLength = def.max;
        input.placeholder = input.dataset.lang === 'fr' ? '' : 'Pas encore traduit';
        input.addEventListener('input', markEmpty);
    });
    function markEmpty() {
        tabs.forEach((tab) => tab.classList.toggle('is-empty', !inputs.find((i) => i.dataset.lang === tab.dataset.lang).value.trim()));
    }
    tabs.forEach((tab) => tab.addEventListener('click', () => showLang(tab.dataset.lang)));
    function showLang(code) {
        tabs.forEach((tab) => tab.classList.toggle('active', tab.dataset.lang === code));
        inputs.forEach((input) => { input.hidden = input.dataset.lang !== code; });
    }
    wrapper.showLang = showLang;
    markEmpty();

    return {
        def, el: wrapper,
        get: () => Object.fromEntries(inputs.map((input) => [input.dataset.lang, textOrNull(input)])),
        files: () => {},
        setPath: (newPath) => {
            wrapper.dataset.path = newPath;
            inputs.forEach((input) => { input.dataset.path = `${newPath}.${input.dataset.lang}`; });
        },
    };
}

// ---------- Image ----------

function imageField(def, value, media, path, original) {
    const id = nextId();
    const state = { path: value || null, file: null, original: original || null };
    const wrapper = el(`
        <div class="field image-field" data-path="${escapeHtml(path)}">
            <span class="field-label">${escapeHtml(def.label)}${def.required ? ' <em class="required">*</em>' : ''}</span>
            <div class="image-picker">
                <div class="image-preview"><img alt=""><span class="image-empty"><i class="fas fa-image"></i> Aucune image</span></div>
                <div class="image-actions">
                    <label class="btn btn-ghost btn-small" for="${id}"><i class="fas fa-upload"></i> <span class="choose-label">Choisir une image</span></label>
                    <input id="${id}" type="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                    <button type="button" class="btn btn-ghost btn-small" data-action="original" hidden><i class="fas fa-undo"></i> Image d'origine</button>
                    <small class="field-hint image-note"></small>
                </div>
            </div>
        </div>`);
    const img = wrapper.querySelector('img');
    const empty = wrapper.querySelector('.image-empty');
    const input = wrapper.querySelector('input[type=file]');
    const originalButton = wrapper.querySelector('[data-action="original"]');
    const note = wrapper.querySelector('.image-note');
    let objectUrl = null;

    function render() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = state.file ? URL.createObjectURL(state.file) : null;
        const src = objectUrl || media[state.path] || media[state.original] || null;
        img.hidden = !src;
        empty.hidden = !!src;
        if (src) img.src = src;
        wrapper.querySelector('.choose-label').textContent = src ? 'Remplacer' : 'Choisir une image';
        const replaced = !!(state.file || state.path);
        originalButton.hidden = !(replaced && state.original);
        note.textContent = state.file ? `Nouvelle image : ${state.file.name} (envoyée à l'enregistrement)` : (!replaced && state.original ? 'Image d\'origine du site' : '');
    }

    input.addEventListener('change', async () => {
        const file = input.files[0];
        input.value = '';
        if (!file) return;
        try {
            note.textContent = 'Préparation de l\'image…';
            state.file = await prepareImage(file);
            state.path = null;
        } catch (e) {
            toast(e instanceof ImageError ? e.message : 'Cette image ne peut pas être utilisée.', 'error');
        }
        render();
    });
    originalButton.addEventListener('click', () => {
        state.file = null;
        state.path = null;
        render();
    });
    render();

    return {
        def, el: wrapper,
        get: () => state.path,
        files: (filePath, map) => { if (state.file) map.set(filePath, state.file); },
        setPath: (newPath) => { wrapper.dataset.path = newPath; },
        original: () => state.original,
    };
}

// ---------- Sous-liste (points, diaporama) ----------

function repeaterField(def, value, media, path) {
    const wrapper = el(`
        <div class="field repeater" data-path="${escapeHtml(path)}">
            <span class="field-label">${escapeHtml(def.label)}</span>
            <div class="repeater-items"></div>
            <button type="button" class="btn btn-ghost btn-small repeater-add"><i class="fas fa-plus"></i> ${escapeHtml(def.add || 'Ajouter')}</button>
        </div>`);
    const list = wrapper.querySelector('.repeater-items');
    const items = [];

    function addItem(rowValues = {}, focus = false) {
        const itemEl = el(`
            <div class="repeater-item">
                <div class="repeater-head">
                    <b class="repeater-number"></b>
                    <div>
                        <button type="button" class="icon-btn" data-move="-1" title="Monter" aria-label="Monter"><i class="fas fa-arrow-up"></i></button>
                        <button type="button" class="icon-btn" data-move="1" title="Descendre" aria-label="Descendre"><i class="fas fa-arrow-down"></i></button>
                        <button type="button" class="icon-btn danger" data-remove title="Retirer" aria-label="Retirer"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            </div>`);
        const item = {
            el: itemEl,
            controls: def.fields.map((field) => createField(field, rowValues[field.name], media, '', rowValues)),
        };
        item.controls.forEach((control) => itemEl.append(control.el));
        itemEl.querySelector('[data-remove]').addEventListener('click', () => {
            items.splice(items.indexOf(item), 1);
            itemEl.remove();
            renumber();
        });
        itemEl.querySelectorAll('[data-move]').forEach((button) => button.addEventListener('click', () => {
            const index = items.indexOf(item);
            const target = index + Number(button.dataset.move);
            if (target < 0 || target >= items.length) return;
            items.splice(index, 1);
            items.splice(target, 0, item);
            items.forEach((entry) => list.append(entry.el));
            renumber();
        }));
        items.push(item);
        list.append(itemEl);
        renumber();
        if (focus) itemEl.querySelector('input, textarea')?.focus();
    }

    function renumber(prefix = wrapper.dataset.path) {
        items.forEach((item, index) => {
            item.el.querySelector('.repeater-number').textContent = `${index + 1}`;
            item.controls.forEach((control) => control.setPath(`${prefix}.${index}.${control.def.name}`));
        });
    }

    (value || []).forEach((row) => addItem(row));
    wrapper.querySelector('.repeater-add').addEventListener('click', () => addItem({}, true));

    return {
        def, el: wrapper,
        get: () => items.map((item) => {
            const row = {};
            item.controls.forEach((control) => {
                row[control.def.name] = control.get();
                if (control.def.original) row[control.def.original] = control.original();
            });
            return row;
        }),
        files: (filePath, map) => items.forEach((item, index) => item.controls.forEach((control) => control.files(`${filePath}.${index}.${control.def.name}`, map))),
        setPath: (newPath) => { wrapper.dataset.path = newPath; renumber(newPath); },
    };
}

// ---------- Erreurs ----------

/** Affiche chaque erreur sous son champ ; renvoie les messages qui n'ont pas trouvé de champ. */
export function showFieldErrors(root, errors = {}) {
    root.querySelectorAll('.is-invalid').forEach((node) => node.classList.remove('is-invalid'));
    root.querySelectorAll('.field-error').forEach((node) => node.remove());
    const unplaced = [];
    let first = null;

    for (const [path, messages] of Object.entries(errors)) {
        const message = Array.isArray(messages) ? messages[0] : messages;
        let target = root.querySelector(`[data-path="${CSS.escape(path)}"]`);
        if (!target) {
            unplaced.push(message);
            continue;
        }
        const field = target.classList.contains('field') ? target : target.closest('.field');
        if (target.dataset.lang && field.showLang) field.showLang(target.dataset.lang);
        field.classList.add('is-invalid');
        const note = el('<small class="field-error"></small>');
        note.textContent = (target.dataset.lang ? `${target.dataset.lang.toUpperCase()} : ` : '') + message;
        field.append(note);
        first ??= field;
    }

    first?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return unplaced;
}
