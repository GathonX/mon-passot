/**
 * Une liste du site (galerie, équipe, circuits, produits, partenaires) : ajouter, modifier, supprimer, réordonner.
 * Tout reste en brouillon jusqu'à « Publier » : un élément ajouté n'est pas encore visible, un élément supprimé
 * l'est encore (et la suppression peut être annulée).
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, reveal, toast, withLoading, confirmDialog } from '../ui.js';
import { buildForm, toFormData } from './form.js';
import { refreshPending, setUnsaved } from '../store.js';

const STATUS = {
    new: '<span class="badge badge-new">Nouveau</span>',
    modified: '<span class="badge badge-draft">Modifié</span>',
    deleted: '<span class="badge badge-delete">Supprimé à la publication</span>',
};

/**
 * @param {HTMLElement} container
 * @param {string} type
 * @param {string} [target]  ce qu'il faut ouvrir : « nouveau », « 3 » (un élément), « 3:points.1.text » (un de ses champs),
 *                           « 3:title:en » (dans une langue)
 */
export async function renderList(container, type, target = '') {
    let list = await api(`/lists/${type}`);
    const root = el(`
        <section class="card list-editor">
            <div class="card-head">
                <div>
                    <h3>${escapeHtml(list.label)}</h3>
                    <p class="card-sub">${escapeHtml(list.description)}</p>
                </div>
                <button type="button" class="btn btn-gold btn-small" data-action="add"><i class="fas fa-plus"></i> Ajouter ${escapeHtml(list.item_with_article)}</button>
            </div>
            <ol class="list-items"></ol>
        </section>`);
    container.append(root);
    const itemsEl = root.querySelector('.list-items');
    let closeEditor = () => {};

    function draw() {
        itemsEl.replaceChildren(...list.items.map(row));
        if (!list.items.length) itemsEl.append(el(`<li class="empty"><i class="fas fa-inbox"></i>Aucun élément. Utilisez « Ajouter ${escapeHtml(list.item_with_article)} ».</li>`));
    }

    function row(item) {
        const visible = list.items.filter((entry) => entry.status !== 'deleted');
        const position = visible.indexOf(item);
        const li = el(`
            <li class="list-item${item.status === 'deleted' ? ' is-deleted' : ''}">
                <span class="list-thumb">${item.thumbnail ? `<img src="${escapeHtml(item.thumbnail)}" alt="" loading="lazy">` : '<i class="fas fa-image"></i>'}</span>
                <div class="list-info">
                    <b>${escapeHtml(item.title || 'Sans titre')}</b>
                    <div>${STATUS[item.status] || ''}</div>
                </div>
                <div class="list-actions">
                    ${item.status === 'deleted' ? `
                        <button type="button" class="btn btn-ghost btn-small" data-action="restore"><i class="fas fa-undo"></i> Annuler la suppression</button>` : `
                        <button type="button" class="icon-btn" data-move="-1" title="Monter" aria-label="Monter"${position <= 0 ? ' disabled' : ''}><i class="fas fa-arrow-up"></i></button>
                        <button type="button" class="icon-btn" data-move="1" title="Descendre" aria-label="Descendre"${position === visible.length - 1 ? ' disabled' : ''}><i class="fas fa-arrow-down"></i></button>
                        <button type="button" class="btn btn-ghost btn-small" data-action="edit"><i class="fas fa-pen"></i> Modifier</button>
                        <button type="button" class="icon-btn danger" data-action="delete" title="Supprimer" aria-label="Supprimer"><i class="fas fa-trash"></i></button>`}
                </div>
            </li>`);

        li.querySelector('[data-action="edit"]')?.addEventListener('click', () => openEditor(item));
        li.querySelector('[data-action="delete"]')?.addEventListener('click', async (event) => {
            const ok = await confirmDialog({
                title: `Supprimer « ${item.title || 'cet élément'} » ?`,
                message: item.status === 'new'
                    ? 'Cet élément n\'a pas encore été publié : il sera supprimé tout de suite.'
                    : 'Il restera visible sur le site jusqu\'à la publication. Vous pourrez annuler d\'ici là.',
                confirm: 'Supprimer',
                danger: true,
            });
            if (!ok) return;
            await action(event.currentTarget, () => api(`/lists/${type}/${item.id}`, { method: 'DELETE' }), (response) => {
                response.item ? Object.assign(item, response.item) : list.items.splice(list.items.indexOf(item), 1);
            });
        });
        li.querySelector('[data-action="restore"]')?.addEventListener('click', (event) => action(event.currentTarget,
            () => api(`/lists/${type}/${item.id}/restore`, { method: 'POST' }),
            (response) => Object.assign(item, response.item)));
        li.querySelectorAll('[data-move]').forEach((button) => button.addEventListener('click', () => move(item, Number(button.dataset.move), button)));
        return li;
    }

    async function action(button, request, apply) {
        try {
            const response = await withLoading(button, request);
            apply(response);
            toast(response.message);
            draw();
            refreshPending();
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            toast(e.message, 'error');
        }
    }

    /** Échange l'élément avec son voisin visible (les éléments supprimés gardent leur place). */
    async function move(item, direction, button) {
        const visible = list.items.filter((entry) => entry.status !== 'deleted');
        const neighbour = visible[visible.indexOf(item) + direction];
        if (!neighbour) return;
        const order = [...list.items];
        const a = order.indexOf(item);
        const b = order.indexOf(neighbour);
        [order[a], order[b]] = [order[b], order[a]];
        let fresh = null;
        await action(button, async () => {
            const response = await api(`/lists/${type}/order`, { method: 'PUT', body: { ids: order.map((entry) => entry.id) } });
            fresh = await api(`/lists/${type}`);
            return response;
        }, () => { list = fresh; });
        const index = list.items.findIndex((entry) => entry.id === item.id);
        itemsEl.querySelectorAll('.list-item')[index]?.querySelector(`[data-move="${direction}"]:not([disabled])`)?.focus();
    }

    function openEditor(item = null, path = '', lang = '') {
        const form = buildForm(list.fields, item?.values || {}, item?.media || {});
        const unsavedId = `list:${type}`;
        const modal = el(`
            <div class="modal" role="dialog" aria-modal="true">
                <form class="modal-card wide" novalidate>
                    <h2><i class="fas ${item ? 'fa-pen' : 'fa-plus'}"></i> <span></span></h2>
                    <div class="modal-body"></div>
                    <div class="modal-actions">
                        <span class="modal-note">Visible sur le site après « Publier ». Les autres langues sont traduites automatiquement depuis le français, sauf celles que vous modifiez.</span>
                        <button type="button" class="btn btn-ghost" data-close>Annuler</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> ${item ? 'Enregistrer' : 'Ajouter'}</button>
                    </div>
                </form>
            </div>`);
        modal.querySelector('h2 span').textContent = item ? `Modifier « ${item.title || list.item} »` : `Ajouter ${list.item_with_article}`;
        modal.querySelector('.modal-body').append(form.element);
        const card = modal.querySelector('form');
        let changed = false;

        const close = async (force = false) => {
            if (!force && changed && !(await confirmDialog({
                title: 'Fermer sans enregistrer ?',
                message: 'Les modifications de ce formulaire seront perdues.',
                confirm: 'Fermer',
                danger: true,
            }))) return;
            setUnsaved(unsavedId, false);
            document.removeEventListener('keydown', onKey);
            modal.remove();
        };
        closeEditor = () => close(true);
        const onKey = (event) => {
            if (event.key === 'Escape' && document.body.lastElementChild === modal) close();
        };
        const markChanged = () => { changed = true; setUnsaved(unsavedId, true); };
        card.addEventListener('input', markChanged);
        card.addEventListener('change', markChanged);
        card.addEventListener('click', (event) => { if (event.target.closest('.repeater-add, [data-remove], [data-move], [data-action="original"]')) markChanged(); });
        modal.querySelector('[data-close]').addEventListener('click', () => close());
        modal.addEventListener('mousedown', (event) => { if (event.target === modal) close(); });
        document.addEventListener('keydown', onKey);

        card.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = card.querySelector('[type=submit]');
            try {
                const response = await withLoading(button, () => api(item ? `/lists/${type}/${item.id}` : `/lists/${type}`, {
                    method: 'POST',
                    form: toFormData(form.collect()),
                    timeout: 180000,
                }));
                if (item) Object.assign(item, response.item);
                else list.items.push(response.item);
                await close(true);
                toast(response.message);
                if (response.warning) toast(response.warning, 'error');
                draw();
                refreshPending();
            } catch (e) {
                if (!(e instanceof ApiError)) throw e;
                const unplaced = form.showErrors(e.errors);
                toast(unplaced[0] || e.message, 'error');
            }
        });

        document.body.append(modal);
        const field = path && [...card.querySelectorAll('.field[data-path]')].find((node) => node.dataset.path === path);
        if (field) {
            if (lang) field.showLang?.(lang);
            reveal(field, field.querySelector('input:not([type=file]):not([hidden]), textarea:not([hidden]), rich-text:not([hidden])'));
        } else if (matchMedia('(hover: hover)').matches) {
            // Pas sur téléphone : le clavier cacherait la moitié du formulaire.
            card.querySelector('input:not([type=file]), textarea, rich-text')?.focus();
        }
    }

    function openTarget() {
        const [id, path, lang] = target.split(':');
        if (id === 'nouveau') return openEditor();
        const index = list.items.findIndex((item) => String(item.id) === id);
        if (index < 0) return toast('Cet élément n\'existe plus.', 'info');
        // Un élément supprimé (pas encore publié) ne s'ouvre pas : on montre sa ligne, avec « Annuler la suppression ».
        reveal(itemsEl.children[index]);
        if (list.items[index].status !== 'deleted') openEditor(list.items[index], path, lang);
    }

    root.querySelector('[data-action="add"]').addEventListener('click', () => openEditor());
    draw();
    if (target) openTarget();

    // Un autre écran s'ouvre (bouton « précédent » du navigateur) : le formulaire ouvert ne reste pas au-dessus.
    return () => closeEditor();
}
