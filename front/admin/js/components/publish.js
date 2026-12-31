/**
 * « Aperçu » : le site avec les modifications pas encore publiées. « Publier » : la liste de ce qui attend, écran par
 * écran, à mettre en ligne ou à annuler.
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, toast, withLoading, confirmDialog } from '../ui.js';
import { refreshPending } from '../store.js';

const STATUS_LABELS = { new: 'Ajouté', modified: 'Modifié', deleted: 'Supprimé' };

function openModal(html, { onClose } = {}) {
    const modal = el(`<div class="modal" role="dialog" aria-modal="true">${html}</div>`);
    const close = () => {
        modal.remove();
        document.removeEventListener('keydown', onKey);
        onClose?.();
    };
    const onKey = (event) => {
        if (event.key === 'Escape' && document.body.lastElementChild === modal) close();
    };
    modal.addEventListener('mousedown', (event) => { if (event.target === modal) close(); });
    modal.addEventListener('click', (event) => { if (event.target.closest('[data-close]')) close(); });
    document.addEventListener('keydown', onKey);
    document.body.append(modal);
    return { modal, close };
}

/**
 * L'aperçu : la page choisie dans un cadre, avec les brouillons appliqués.
 * @param {string|null} page  la page à montrer d'abord (ex. « Nous »)
 */
export async function openPreview(page = null) {
    const { modal } = openModal(`
        <div class="modal-card preview-card">
            <div class="preview-head">
                <h2><i class="fas fa-eye"></i> Aperçu</h2>
                <div class="preview-tabs"></div>
                <div class="preview-tools">
                    <a class="btn btn-ghost btn-small" target="_blank" rel="noopener" data-open><i class="fas fa-up-right-from-square"></i> Nouvel onglet</a>
                    <button type="button" class="icon-btn" data-close title="Fermer" aria-label="Fermer"><i class="fas fa-times"></i></button>
                </div>
            </div>
            <div class="preview-frame"><div class="loading">Chargement…</div></div>
            <p class="preview-note"></p>
        </div>`);

    let data;
    try {
        data = await api('/preview');
    } catch (e) {
        modal.querySelector('.preview-frame').innerHTML = `<div class="empty"><i class="fas fa-exclamation-triangle"></i>${escapeHtml(e.message)}</div>`;
        return;
    }

    const tabs = modal.querySelector('.preview-tabs');
    const frame = modal.querySelector('.preview-frame');
    const openLink = modal.querySelector('[data-open]');
    modal.querySelector('.preview-note').textContent = `Seul l'administrateur voit cet aperçu (lien valable ${data.minutes} minutes). Les visiteurs voient le site publié.`;
    tabs.innerHTML = data.pages.map((entry) => `<button type="button" class="tab" data-page="${escapeHtml(entry.page)}">${escapeHtml(entry.label)}</button>`).join('');

    function select(entry) {
        tabs.querySelectorAll('.tab').forEach((tab) => tab.classList.toggle('active', tab.dataset.page === entry.page));
        openLink.href = entry.url;
    }

    function show(pageName) {
        const entry = data.pages.find((p) => p.page === pageName) || data.pages[0];
        select(entry);
        frame.innerHTML = '<div class="loading">Chargement…</div>';
        const iframe = el(`<iframe title="Aperçu : ${escapeHtml(entry.label)}"></iframe>`);
        iframe.addEventListener('load', () => {
            frame.querySelector('.loading')?.remove();
            // Une autre page ouverte par un lien de l'aperçu : l'onglet suit.
            const opened = data.pages.find((p) => iframe.contentWindow.location.pathname === `/${p.page}.html`);
            if (opened) select(opened);
        });
        iframe.src = entry.url;
        frame.append(iframe);
    }
    tabs.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-page]');
        if (tab) show(tab.dataset.page);
    });
    show(page);
}

/**
 * La fenêtre « Publier » : ce qui attend, écran par écran.
 */
export async function openPublish() {
    const { modal, close } = openModal(`
        <div class="modal-card wide publish-card">
            <h2><i class="fas fa-cloud-arrow-up"></i> Publier les modifications</h2>
            <div class="publish-body"><div class="loading">Chargement…</div></div>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" data-close>Fermer</button>
                <button type="button" class="btn btn-ghost" data-action="preview"><i class="fas fa-eye"></i> Aperçu</button>
                <button type="button" class="btn btn-gold" data-action="publish-all" disabled><i class="fas fa-cloud-arrow-up"></i> Tout publier</button>
            </div>
        </div>`);
    const body = modal.querySelector('.publish-body');
    const publishAll = modal.querySelector('[data-action="publish-all"]');

    async function load() {
        const drafts = await refreshPending();
        if (!drafts) {
            body.innerHTML = '<div class="empty"><i class="fas fa-exclamation-triangle"></i>La liste n\'a pas pu être chargée. Réessayez.</div>';
            return;
        }
        publishAll.disabled = drafts.total === 0;
        publishAll.innerHTML = `<i class="fas fa-cloud-arrow-up"></i> Tout publier (${drafts.total})`;
        if (!drafts.total) {
            body.innerHTML = '<div class="empty"><i class="fas fa-check-circle"></i>Tout est publié : le site est à jour.</div>';
            return;
        }
        body.innerHTML = `
            <p class="intro">Ces modifications ne sont pas encore visibles par les visiteurs. Vérifiez-les avec l'aperçu, puis publiez-les.</p>
            ${drafts.sections.map((section) => `
                <section class="publish-section" data-section="${escapeHtml(section.section)}">
                    <div class="publish-section-head">
                        <b>${escapeHtml(section.label)}</b> <span class="nav-badge">${section.count}</span>
                        <div>
                            <button type="button" class="btn btn-ghost btn-small" data-action="discard"><i class="fas fa-undo"></i> Annuler</button>
                            <button type="button" class="btn btn-primary btn-small" data-action="publish"><i class="fas fa-cloud-arrow-up"></i> Publier</button>
                        </div>
                    </div>
                    <ul>${section.changes.map((change) => `<li><span class="badge ${change.status === 'deleted' ? 'badge-delete' : change.status === 'new' ? 'badge-new' : 'badge-draft'}">${STATUS_LABELS[change.status] || 'Modifié'}</span> ${escapeHtml(change.label)}</li>`).join('')}</ul>
                </section>`).join('')}`;
    }

    async function run(button, path, section, confirmOptions) {
        if (confirmOptions && !(await confirmDialog(confirmOptions))) return;
        try {
            const response = await withLoading(button, () => api(path, { method: 'POST', body: section ? { section } : {} }));
            toast(response.message, path.endsWith('discard') ? 'info' : 'success');
            window.dispatchEvent(new CustomEvent('admin:content-changed'));
            await load();
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            toast(e.message, 'error');
        }
    }

    body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const section = button.closest('[data-section]');
        const label = section.querySelector('b').textContent;
        if (button.dataset.action === 'publish') {
            run(button, '/drafts/publish', section.dataset.section);
        } else {
            run(button, '/drafts/discard', section.dataset.section, {
                title: `Annuler les modifications de « ${label} » ?`,
                message: 'Le contenu publié reste tel quel ; les modifications en attente de cet écran sont retirées. Vous pourrez les récupérer dans « Historique et sauvegarde ».',
                confirm: 'Annuler les modifications',
                danger: true,
            });
        }
    });
    publishAll.addEventListener('click', () => run(publishAll, '/drafts/publish', null, {
        title: 'Tout publier ?',
        message: 'Toutes les modifications en attente deviennent visibles par les visiteurs.',
        confirm: 'Tout publier',
    }));
    modal.querySelector('[data-action="preview"]').addEventListener('click', () => openPreview());

    await load();
    return close;
}
