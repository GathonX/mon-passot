/**
 * Les images d'un écran, rangées par bloc de la page : remplacer (l'image est réduite avant l'envoi), changer sa
 * description, revenir à l'image d'origine. Rien n'est public avant « Publier ».
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, reveal, toast, withLoading, confirmDialog } from '../ui.js';
import { prepareImage, ImageError } from '../resize.js';
import { refreshPending, setUnsaved } from '../store.js';

/**
 * @param {HTMLElement} container
 * @param {{key: string, images: Array<object>}} section
 * @param {string} [target]  l'image à montrer
 */
export function renderImages(container, section, target = '') {
    const groups = new Map();
    section.images.forEach((image) => {
        if (!groups.has(image.group)) groups.set(image.group, []);
        groups.get(image.group).push(image);
    });

    const root = el('<div class="images-editor"></div>');
    root.append(el(`<p class="intro"><i class="fas fa-info-circle"></i> Les images envoyées sont réduites automatiquement (2000 pixels au plus). Gardez le même format (paysage ou portrait) que l'image d'origine pour ne pas changer la mise en page.</p>`));
    for (const [name, images] of groups) {
        const card = el(`<section class="card"><div class="card-head"><h3>${escapeHtml(name)}</h3></div><div class="image-grid"></div></section>`);
        images.forEach((image) => card.querySelector('.image-grid').append(imageTile(section.key, image)));
        root.append(card);
    }
    if (!groups.size) root.append(el('<div class="card empty"><i class="fas fa-image"></i>Cet écran n\'a pas d\'image à modifier.</div>'));
    container.append(root);
    if (target) reveal([...root.querySelectorAll('.image-tile')].find((tile) => tile.dataset.key === target));

    return () => section.images.forEach((image) => setUnsaved(`image:${section.key}:${image.key}`, false));
}

function imageTile(sectionKey, image) {
    const tile = el('<article class="image-tile"></article>');
    tile.dataset.key = image.key;
    const unsavedId = `image:${sectionKey}:${image.key}`;

    function draw() {
        tile.innerHTML = `
            <div class="image-frame">
                <img src="${escapeHtml(image.url)}" alt="" loading="lazy">
                <div class="image-badges">
                    ${image.draft ? '<span class="badge badge-draft">Non publié</span>' : ''}
                    ${image.replaced ? '<span class="badge badge-new">Remplacée</span>' : ''}
                </div>
            </div>
            <div class="image-body">
                <b>${escapeHtml(image.label)}</b>
                ${image.has_alt ? `
                    <div class="field alt-field">
                        <label for="alt-${escapeHtml(image.key)}">Description de l'image</label>
                        <div class="inline-input">
                            <input id="alt-${escapeHtml(image.key)}" type="text" maxlength="200">
                            <button type="button" class="btn btn-ghost btn-small" data-action="alt" hidden><i class="fas fa-save"></i> Enregistrer</button>
                        </div>
                    </div>` : '<small class="field-hint">Image de fond (sans description).</small>'}
                <div class="image-buttons">
                    <label class="btn btn-primary btn-small"><i class="fas fa-upload"></i> Remplacer<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label>
                    ${image.replaced ? '<button type="button" class="btn btn-ghost btn-small" data-action="reset"><i class="fas fa-undo"></i> Image d\'origine</button>' : ''}
                </div>
            </div>`;

        const alt = tile.querySelector('input[type=text]');
        const altButton = tile.querySelector('[data-action="alt"]');
        if (alt) {
            alt.value = image.alt ?? '';
            alt.addEventListener('input', () => {
                const changed = alt.value !== (image.alt ?? '');
                altButton.hidden = !changed;
                setUnsaved(unsavedId, changed);
            });
            alt.addEventListener('keydown', (event) => event.key === 'Enter' && altButton.click());
            altButton.addEventListener('click', () => send({ alt: alt.value }, altButton));
        }

        const fileInput = tile.querySelector('input[type=file]');
        fileInput.addEventListener('change', async () => {
            const file = fileInput.files[0];
            fileInput.value = '';
            if (!file) return;
            const button = fileInput.closest('label');
            button.classList.add('is-loading');
            try {
                const ready = await prepareImage(file);
                await send({ image: ready, ...(alt && alt.value !== (image.alt ?? '') ? { alt: alt.value } : {}) }, null);
            } catch (e) {
                if (e instanceof ImageError) toast(e.message, 'error');
                else if (!(e instanceof ApiError)) throw e;
            } finally {
                button.classList.remove('is-loading');
            }
        });

        tile.querySelector('[data-action="reset"]')?.addEventListener('click', async (event) => {
            const ok = await confirmDialog({
                title: 'Revenir à l\'image d\'origine ?',
                message: 'L\'image envoyée sera retirée à la publication et l\'image d\'origine du site reviendra.',
                confirm: 'Revenir à l\'origine',
            });
            if (ok) send({ reset: '1' }, event.currentTarget);
        });
    }

    async function send(fields, button) {
        const form = new FormData();
        for (const [name, value] of Object.entries(fields)) {
            value instanceof File ? form.append(name, value, value.name) : form.append(name, value);
        }
        tile.classList.add('is-busy');
        try {
            const response = await withLoading(button, () => api(`/sections/${sectionKey}/images/${image.key}`, { method: 'POST', form, timeout: 120000 }));
            Object.assign(image, response.image);
            setUnsaved(unsavedId, false);
            toast(response.message);
            draw();
            refreshPending();
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            toast(e.field('image') || e.field('alt') || e.message, 'error');
        } finally {
            tile.classList.remove('is-busy');
        }
    }

    draw();
    return tile;
}
