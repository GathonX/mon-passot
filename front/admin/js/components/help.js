/**
 * L'aide (back/config/admin_help.php) : le bouton « ? » de la barre du haut montre les explications utiles à l'écran
 * ouvert, sans le quitter ; l'écran « Aide » (views/help.js) les montre toutes.
 */
import { api } from '../api.js';
import { el, escapeHtml } from '../ui.js';

const MAX = 5;
let loading = null;

/** Tous les sujets de l'aide (chargés une seule fois). */
export function helpTopics() {
    loading ??= api('/help').then((data) => data.topics).catch((e) => {
        loading = null;
        throw e;
    });
    return loading;
}

/** Le nombre de parties de l'adresse que dit un écran (« /s/accueil », « * » pour n'importe laquelle), ou -1 si ce n'est pas celui-là. */
function precision(screen, path) {
    const wanted = screen.split('/').filter(Boolean);
    const parts = path.split('/').filter(Boolean);
    if (!wanted.length) return parts.length ? -1 : 0;
    return wanted.every((part, i) => part === '*' ? parts[i] : part === parts[i]) ? wanted.length : -1;
}

/** Les sujets utiles à un écran, le plus précis d'abord. */
export function topicsFor(topics, path) {
    return topics
        .map((topic) => ({ topic, score: Math.max(...topic.screens.map((screen) => precision(screen, path))) }))
        .filter((entry) => entry.score >= 0)
        .sort((a, b) => b.score - a.score)
        .slice(0, MAX)
        .map((entry) => entry.topic);
}

/** Un texte de l'aide : les noms de l'écran en gras, sans couper une ligne juste après « ou avant » : ; ? ! */
function helpText(text) {
    return escapeHtml(text.replace(/« /g, '«\u00a0').replace(/ ([»:;?!])/g, '\u00a0$1')).replace(/«.+?»/g, '<b>$&</b>');
}

/** Un sujet à déplier : l'introduction, les étapes et les liens. */
export function topicCard(topic) {
    return el(`
        <details class="help-topic" data-anchor="${escapeHtml(topic.id)}">
            <summary><i class="fas ${escapeHtml(topic.icon)}"></i> <span>${helpText(topic.title)}</span> <i class="fas fa-chevron-down"></i></summary>
            <div class="help-body">
                <p>${helpText(topic.intro)}</p>
                <ol>${topic.steps.map((step) => `<li>${helpText(step)}</li>`).join('')}</ol>
                ${topic.links.length ? `<div class="help-links">${topic.links.map((link) => `<a class="btn btn-ghost btn-small" href="#${escapeHtml(link.path)}"><i class="fas fa-arrow-right"></i> ${escapeHtml(link.label)}</a>`).join('')}</div>` : ''}
            </div>
        </details>`);
}

/** L'adresse de l'écran ouvert, avec son onglet (« /s/accueil » montre l'onglet « Textes »). */
function currentPath() {
    const tab = document.querySelector('.view .section-head .tab.active')?.getAttribute('href');
    return (tab || location.hash).replace(/^#/, '') || '/';
}

export function setupHelp() {
    const button = document.getElementById('helpButton');
    const panel = document.getElementById('helpPanel');
    const list = document.getElementById('helpItems');

    function close() {
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');
    }

    button.addEventListener('click', async () => {
        if (!panel.hidden) return close();
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        list.innerHTML = '<p class="bell-empty">Chargement…</p>';
        try {
            const topics = topicsFor(await helpTopics(), currentPath());
            list.replaceChildren(...topics.map(topicCard));
            if (!topics.length) list.innerHTML = '<p class="bell-empty">Pas d\'explication particulière pour cet écran.</p>';
        } catch (e) {
            list.innerHTML = `<p class="bell-empty">${escapeHtml(e.message)}</p>`;
        }
    });

    // Un seul sujet ouvert à la fois : la petite fenêtre reste lisible.
    list.addEventListener('toggle', (event) => {
        if (event.target.open) list.querySelectorAll('details[open]').forEach((other) => { if (other !== event.target) other.open = false; });
    }, true);
    panel.addEventListener('click', (event) => { if (event.target.closest('a')) close(); });
    document.addEventListener('click', (event) => { if (!panel.hidden && !event.target.closest('#helper')) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !panel.hidden) { close(); button.focus(); } });
    window.addEventListener('hashchange', close);

    return { reset: close };
}
