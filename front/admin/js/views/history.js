/**
 * « Historique et sauvegarde » : revenir en arrière après une erreur (chaque publication ou annulation garde l'état
 * d'avant), créer un point de restauration, et télécharger une copie du contenu du site.
 */
import { api } from '../api.js';
import { el, escapeHtml, toast, withLoading, confirmDialog } from '../ui.js';
import { refreshPending } from '../store.js';

const DATE = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
const SUMMARY_SHOWN = 3;

/** Un poids lisible : « 12 Ko », « 3,4 Mo ». */
function size(bytes) {
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} Ko`;
    return `${(bytes / 1024 / 1024).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} Mo`;
}

export async function render(container, params, { routes }) {
    const first = await api('/history');
    const sections = first.sections;
    const options = Object.entries(sections).map(([key, label]) => `<option value="${key}">${escapeHtml(label)}</option>`).join('');

    container.append(el(`
        <div class="history">
            <p class="intro">Avant chaque publication ou annulation, l'état de l'écran est gardé ici. Après une erreur, revenez en arrière en un clic : le retour en arrière s'annule de la même façon. Les ${first.keep} dernières actions de chaque écran sont gardées.</p>

            <div class="history-tools">
                <section class="card" data-anchor="sauvegarde">
                    <div class="card-head"><div><h2><i class="fas fa-download"></i> Sauvegarde</h2><p>Une copie de tout le contenu du site, à garder sur votre ordinateur.</p></div></div>
                    <div class="backup-buttons">
                        <button type="button" class="btn btn-primary" data-backup="1"><i class="fas fa-file-zipper"></i> Sauvegarde complète <span class="backup-size" data-size="full"></span></button>
                        <button type="button" class="btn btn-ghost" data-backup="0"><i class="fas fa-file-lines"></i> Textes seulement <span class="backup-size" data-size="text"></span></button>
                    </div>
                    <p class="field-hint backup-note">Complète : les textes et les images envoyées depuis l'administration. Les messages des visiteurs et les mots de passe n'y sont jamais mis.</p>
                </section>

                <form class="card point-form" data-anchor="point" novalidate>
                    <div class="card-head"><div><h2><i class="fas fa-bookmark"></i> Point de restauration</h2><p>Avant de gros changements, gardez l'état actuel sous un nom. Il n'est jamais effacé automatiquement.</p></div></div>
                    <label class="field"><span>Nom du point</span><input type="text" name="label" maxlength="120" placeholder="Par exemple : Avant les changements de janvier"></label>
                    <div class="point-row">
                        <label class="field"><span>Pour</span><select name="section"><option value="all">Tous les écrans</option>${options}</select></label>
                        <button type="submit" class="btn btn-gold"><i class="fas fa-bookmark"></i> Créer le point</button>
                    </div>
                </form>
            </div>

            <section class="card">
                <div class="card-head">
                    <div><h2><i class="fas fa-clock-rotate-left"></i> Dernières actions</h2><p>Les plus récentes en premier.</p></div>
                    <select class="input history-filter" aria-label="Écran"><option value="">Tous les écrans</option>${options}</select>
                </div>
                <ul class="history-items"></ul>
                <div class="history-more" hidden><button type="button" class="btn btn-ghost">Voir les actions plus anciennes</button></div>
            </section>
        </div>`));

    const list = container.querySelector('.history-items');
    const more = container.querySelector('.history-more');
    const filter = container.querySelector('.history-filter');
    const items = new Map();

    function renderItem(item) {
        const shown = item.summary.slice(0, SUMMARY_SHOWN);
        const hidden = item.summary.slice(SUMMARY_SHOWN);
        const node = el(`
            <li class="history-item kind-${item.kind}" data-id="${item.id}">
                <span class="history-icon"><i class="fas ${item.icon}"></i></span>
                <div class="history-info">
                    <div class="history-line">
                        <b>${escapeHtml(item.kind_label)}</b>
                        <span class="badge badge-section">${escapeHtml(item.section_label)}</span>
                        ${item.pinned ? '<span class="badge badge-pinned"><i class="fas fa-thumbtack"></i> Protégé</span>' : ''}
                    </div>
                    ${item.label ? `<div class="history-label">« ${escapeHtml(item.label)} »</div>` : ''}
                    <small class="history-meta">${escapeHtml(DATE.format(new Date(item.created_at)))}${item.author ? ` · par ${escapeHtml(item.author)}` : ''}</small>
                    ${item.summary.length ? `<ul class="history-summary">${shown.map((line) => `<li>${escapeHtml(line)}</li>`).join('')}${hidden.map((line) => `<li hidden>${escapeHtml(line)}</li>`).join('')}</ul>` : ''}
                    ${hidden.length ? `<button type="button" class="link-btn" data-action="expand">Voir les ${hidden.length} autres</button>` : ''}
                </div>
                <div class="history-actions">
                    <button type="button" class="btn btn-ghost btn-small" data-action="restore"><i class="fas fa-clock-rotate-left"></i> ${escapeHtml(item.undo_label)}</button>
                    <button type="button" class="icon-btn${item.pinned ? ' is-on' : ''}" data-action="pin" title="${item.pinned ? 'Ne plus protéger' : 'Protéger : ne jamais effacer automatiquement'}" aria-label="${item.pinned ? 'Ne plus protéger' : 'Protéger'}"><i class="fas fa-thumbtack"></i></button>
                    <button type="button" class="icon-btn danger" data-action="delete" title="Supprimer de l'historique" aria-label="Supprimer de l'historique"><i class="fas fa-trash"></i></button>
                </div>
            </li>`);
        items.set(item.id, item);
        return node;
    }

    function show(page, append = false) {
        if (!append) {
            list.replaceChildren();
            items.clear();
        }
        page.data.forEach((item) => list.append(renderItem(item)));
        if (!list.children.length) {
            list.append(el('<li class="empty"><i class="fas fa-clock-rotate-left"></i>Rien pour l\'instant. Dès la prochaine publication, l\'état d\'avant sera gardé ici.</li>'));
        }
        more.hidden = !page.has_more;
    }

    const query = (extra = '') => {
        const params = new URLSearchParams();
        if (filter.value) params.set('section', filter.value);
        if (extra) params.set('before', extra);
        const text = params.toString();
        return `/history${text ? `?${text}` : ''}`;
    };
    const reload = async () => show(await api(query()));

    show(first);

    filter.addEventListener('change', () => reload().catch((e) => toast(e.message, 'error')));
    more.querySelector('button').addEventListener('click', async (event) => {
        const last = [...items.keys()].pop();
        try {
            show(await withLoading(event.currentTarget, () => api(query(last))), true);
        } catch (e) {
            toast(e.message, 'error');
        }
    });

    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const row = button.closest('[data-id]');
        const item = items.get(Number(row.dataset.id));

        if (button.dataset.action === 'expand') {
            row.querySelectorAll('.history-summary li[hidden]').forEach((line) => { line.hidden = false; });
            button.remove();
            return;
        }

        try {
            if (button.dataset.action === 'restore') {
                const later = item.later_count
                    ? ` Attention : ${item.later_count === 1 ? 'le changement fait ensuite sur cet écran sera aussi défait' : `les ${item.later_count} changements faits ensuite sur cet écran seront aussi défaits`}.`
                    : '';
                const pending = routes.find((route) => route.key === item.section)?.pending || 0;
                const replaced = pending
                    ? ` ${pending === 1 ? 'La modification en attente' : `Les ${pending} modifications en attente`} sur cet écran ${pending === 1 ? 'sera remplacée' : 'seront remplacées'} (${pending === 1 ? 'elle reste récupérable' : 'elles restent récupérables'} ici).`
                    : '';
                const confirmed = await confirmDialog({
                    title: `${item.undo_label} ?`,
                    message: `« ${item.section_label} » : ${item.result}${later}${replaced} Vous pourrez annuler ce retour en arrière depuis cet écran.`,
                    confirm: item.undo_label,
                });
                if (!confirmed) return;
                const response = await withLoading(button, () => api(`/history/${item.id}/restore`, { method: 'POST' }));
                toast(response.message, response.missing_files ? 'info' : 'success');
                refreshPending();
                await reload();
            } else if (button.dataset.action === 'pin') {
                const response = await withLoading(button, () => api(`/history/${item.id}`, { method: 'PATCH', body: { pinned: !item.pinned } }));
                row.replaceWith(renderItem(response.data));
                toast(response.message, 'info');
            } else if (button.dataset.action === 'delete') {
                const confirmed = await confirmDialog({
                    title: 'Supprimer de l\'historique ?',
                    message: 'On ne pourra plus revenir à cet état. Le site ne change pas.',
                    confirm: 'Supprimer',
                    danger: true,
                });
                if (!confirmed) return;
                const response = await withLoading(button, () => api(`/history/${item.id}`, { method: 'DELETE' }));
                items.delete(item.id);
                row.remove();
                if (!list.children.length) await reload();
                toast(response.message, 'info');
            }
        } catch (e) {
            toast(e.message, 'error');
        }
    });

    // Point de restauration
    const pointForm = container.querySelector('.point-form');
    pointForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const field = pointForm.elements.label.closest('.field');
        field.classList.remove('is-invalid');
        field.querySelector('.field-error')?.remove();
        try {
            const response = await withLoading(pointForm.querySelector('[type="submit"]'), () => api('/history/points', {
                method: 'POST',
                body: { label: pointForm.elements.label.value.trim(), section: pointForm.elements.section.value },
            }));
            pointForm.elements.label.value = '';
            toast(response.message);
            await reload();
        } catch (e) {
            const message = e.field?.('label');
            if (message) {
                field.classList.add('is-invalid');
                const error = el('<small class="field-error"></small>');
                error.textContent = message;
                field.append(error);
                pointForm.elements.label.focus();
            } else {
                toast(e.message, 'error');
            }
        }
    });

    // Sauvegarde : un lien temporaire, téléchargé par le navigateur lui-même (progression, reprise).
    api('/backup/info').then((info) => {
        container.querySelector('[data-size="full"]').textContent = `(${size(info.full_bytes)})`;
        container.querySelector('[data-size="text"]').textContent = `(${size(info.text_bytes)})`;
    }).catch(() => {});

    container.querySelectorAll('[data-backup]').forEach((button) => button.addEventListener('click', async () => {
        try {
            const { path } = await withLoading(button, () => api('/backup/link', { method: 'POST', body: { photos: button.dataset.backup === '1' } }));
            const link = el(`<a href="${escapeHtml(path)}" download hidden></a>`);
            document.body.append(link);
            link.click();
            link.remove();
            toast('Le téléchargement commence : le fichier .zip arrive dans vos téléchargements.', 'info');
        } catch (e) {
            toast(e.message, 'error');
        }
    }));

    return null;
}
