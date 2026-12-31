/**
 * Tableau de bord : la recherche, ce qui attend la publication, et tous les écrans.
 */
import { escapeHtml } from '../ui.js';
import { refreshPending, refreshUnread } from '../store.js';
import { openPublish, openPreview } from '../components/publish.js';
import { searchBox } from '../components/search.js';

export async function render(container, params, { routes }) {
    const links = routes.filter((route) => route.path !== '/' && !route.hidden && !route.path.includes(':'));
    const [drafts, unread] = await Promise.all([refreshPending(), refreshUnread()]);
    const total = drafts?.total || 0;

    container.innerHTML = `
        <section class="card finder-card-large"><h2>Que voulez-vous modifier ?</h2></section>
        <div class="card pending-card${total ? ' has-pending' : ''}">
            <i class="fas ${total ? 'fa-cloud-arrow-up' : 'fa-check-circle'}"></i>
            <div>
                <b>${total ? `${total} modification${total > 1 ? 's' : ''} en attente de publication` : 'Le site est à jour'}</b>
                <span>${total ? 'Vérifiez-les avec l\'aperçu, puis publiez-les pour que les visiteurs les voient.' : 'Toutes les modifications enregistrées sont publiées.'}</span>
            </div>
            ${total ? '<div class="pending-actions"><button type="button" class="btn btn-ghost" data-action="preview"><i class="fas fa-eye"></i> Aperçu</button><button type="button" class="btn btn-gold" data-action="publish"><i class="fas fa-cloud-arrow-up"></i> Publier</button></div>' : ''}
        </div>
        <p class="intro">Ou choisissez un écran :</p>
        <div class="grid">
            ${links.map((route) => {
                const pending = route.badge === 'messages' ? unread || 0 : drafts?.sections.find((entry) => entry.section === route.key)?.count || 0;
                return `
                <a href="#${route.path}" class="card stat">
                    <i class="fas ${route.icon}"></i>
                    <div><b>${escapeHtml(route.title)}</b><span>${escapeHtml(route.description || '')}</span></div>
                    ${pending ? `<span class="nav-badge" title="${route.badge === 'messages' ? 'Messages non lus' : 'Modifications en attente'}">${pending}</span>` : ''}
                </a>`;
            }).join('')}
        </div>`;

    container.querySelector('.finder-card-large').append(searchBox({ large: true }).element);
    container.querySelector('[data-action="publish"]')?.addEventListener('click', () => openPublish());
    container.querySelector('[data-action="preview"]')?.addEventListener('click', () => openPreview());
}
