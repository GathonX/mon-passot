/**
 * Tableau de bord : accès rapide aux écrans de l'administration.
 */
import { escapeHtml } from '../ui.js';

export function render(container, params, { routes }) {
    const links = routes.filter((route) => route.path !== '/' && !route.hidden && !route.path.includes(':'));
    container.innerHTML = `
        <p class="intro">Bienvenue dans l'administration du site. Choisissez ce que vous voulez modifier.</p>
        <div class="grid">
            ${links.map((route) => `
                <a href="#${route.path}" class="card stat">
                    <i class="fas ${route.icon}"></i>
                    <div><b>${escapeHtml(route.title)}</b><span>${escapeHtml(route.description || '')}</span></div>
                </a>`).join('')}
        </div>
        ${links.length ? '' : '<div class="card empty"><i class="fas fa-tools"></i>Les écrans de modification arrivent à l\'étape suivante.</div>'}`;
}
