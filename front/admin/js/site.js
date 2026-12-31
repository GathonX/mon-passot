/**
 * Le bouton « Modifier » du site public, pour l'administrateur connecté sur cet appareil (« Voir le site ») : il mène à
 * l'écran de l'admin qui modifie la page regardée, ou à l'une de ses parties. Un visiteur ne télécharge jamais ce
 * fichier (voir AdminButton.php), et rien ne s'affiche si la connexion a expiré.
 */
import { api, session, shareActivity } from './api.js';
import { escapeHtml } from './ui.js';
import { sectionTabs } from './components/tabs.js';

// Dans un « shadow root » : la feuille de style de la page ne touche pas au bouton, et le bouton ne touche pas à la page.
const STYLE = `
    :host { all: initial; }
    * { box-sizing: border-box; font-family: Quicksand, Arial, sans-serif; }
    [hidden] { display: none !important; }
    .button {
        position: fixed; left: calc(var(--left, 16px) + var(--shift-x, 0px)); bottom: calc(16px + var(--shift-y, 0px)); z-index: 9995; display: inline-flex; align-items: center; gap: 8px; height: 44px; padding: 0 18px;
        border: 0; border-radius: 999px; background: #d9a441; color: #0d1f1a; font-size: 15px; font-weight: 700; line-height: 1; cursor: pointer; box-shadow: 0 8px 24px rgba(0, 0, 0, .35);
    }
    .button:hover { background: #e6b65c; }
    .button:focus-visible, a:focus-visible, .foot button:focus-visible { outline: 3px solid #4ade80; outline-offset: 2px; }
    .count { min-width: 22px; padding: 4px 7px; border-radius: 999px; background: #0d1f1a; color: #d9a441; font-size: 12px; text-align: center; }
    .panel {
        position: fixed; left: calc(var(--left, 16px) + var(--shift-x, 0px)); bottom: calc(72px + var(--shift-y, 0px)); z-index: 9995; width: min(360px, calc(100vw - var(--left, 16px) - 16px)); max-height: min(75vh, 620px); overflow: auto;
        padding: 18px; border-radius: 16px; background: #fff; color: #16302a; font-size: 14px; line-height: 1.45; box-shadow: 0 18px 50px rgba(0, 0, 0, .45);
    }
    h2 { margin: 0 0 6px; font-size: 17px; line-height: 1.3; }
    p { margin: 0 0 12px; }
    .note { color: #5d7269; font-size: 13px; }
    .pending { padding: 10px 12px; border-radius: 10px; background: #fdf4e1; font-size: 13px; }
    .main { display: block; margin-bottom: 14px; padding: 12px 14px; border-radius: 10px; background: #0d1f1a; color: #fff; font-weight: 700; text-align: center; text-decoration: none; }
    .main:hover { background: #1c3a31; }
    .title { margin: 0 0 4px; color: #5d7269; font-size: 12px; font-weight: 700; }
    ul { margin: 0 0 12px; padding: 0; list-style: none; }
    li a { display: block; padding: 9px 10px; border-radius: 8px; color: #16302a; font-weight: 600; text-decoration: none; }
    li a:hover { background: #eef6f1; }
    .foot { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 14px; padding-top: 12px; border-top: 1px solid #dfe9e4; }
    .foot a, .foot button { padding: 4px 0; border: 0; background: none; color: #16302a; font-size: 13px; font-weight: 700; text-decoration: underline; cursor: pointer; }
`;

const link = (path, label) => `<li><a href="/admin/#${path}">${escapeHtml(label)}</a></li>`;

/**
 * Garde le bouton dans la partie visible de l'écran. Sur téléphone, une page plus large que l'écran (l'Accueil) place ce
 * qui est fixé en bas hors de vue.
 */
function keepInSight(host) {
    const visible = window.visualViewport;
    if (!visible) return;
    const place = () => {
        host.style.setProperty('--shift-x', `${Math.max(0, visible.offsetLeft)}px`);
        host.style.setProperty('--shift-y', `${Math.max(0, window.innerHeight - visible.offsetTop - visible.height)}px`);
    };
    visible.addEventListener('resize', place);
    visible.addEventListener('scroll', place);
    window.addEventListener('load', place);
    place();
}

async function start() {
    const page = document.querySelector('script[data-admin-page]')?.dataset.adminPage;
    const { sections } = await api('/sections');
    const current = sections.find((section) => section.key !== 'commun' && section.page === page);
    const common = sections.find((section) => section.key === 'commun');
    if (!current || !common) return;

    const pending = current.pending + common.pending;
    const host = document.createElement('div');
    // La page carte a déjà ses boutons de zoom dans ce coin.
    if (page === 'index') host.style.setProperty('--left', '72px');
    const root = host.attachShadow({ mode: 'open' });
    root.innerHTML = `
        <style>${STYLE}</style>
        <div class="panel" id="panel" role="dialog" aria-label="Modifier cette page" hidden>
            <h2>${escapeHtml(current.label)}</h2>
            <p class="note">Vous êtes connecté à l'administration : ce bouton n'est visible que par vous, jamais par les visiteurs.</p>
            ${pending ? `<p class="pending">${pending > 1 ? `${pending} modifications ne sont pas encore publiées` : 'Une modification n\'est pas encore publiée'} : cette page montre ce que voient les visiteurs.</p>` : ''}
            <a class="main" href="/admin/#/s/${escapeHtml(current.key)}">Modifier cette page</a>
            <p class="title">Ou aller directement à</p>
            <ul>${link(`/s/${common.key}`, 'Menu, pied de page et coordonnées')}</ul>
            <div class="foot">
                <a href="/admin/">Tableau de bord</a>
                <button type="button" data-action="logout">Me déconnecter</button>
                <button type="button" data-action="close">Fermer</button>
            </div>
        </div>
        <button type="button" class="button" aria-expanded="false" aria-controls="panel"><span aria-hidden="true">✎</span> Modifier${pending ? ` <span class="count" title="Modifications pas encore publiées">${pending}</span>` : ''}</button>`;
    document.body.append(host);
    keepInSight(host);

    const panel = root.querySelector('.panel');
    const button = root.querySelector('.button');
    let partsLoaded = false;

    /** Les parties de la page (les onglets de son écran), demandées à la première ouverture. */
    async function loadParts() {
        if (partsLoaded) return;
        partsLoaded = true;
        try {
            const tabs = sectionTabs(await api(`/sections/${current.key}`));
            root.querySelector('ul').insertAdjacentHTML('afterbegin', tabs.map((tab) => link(`/s/${current.key}/${tab.id}`, tab.label)).join(''));
        } catch {
            partsLoaded = false;
        }
    }

    function toggle(open) {
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        if (open) loadParts();
    }

    button.addEventListener('click', () => toggle(panel.hidden));
    root.querySelector('[data-action="close"]').addEventListener('click', () => { toggle(false); button.focus(); });
    root.querySelector('[data-action="logout"]').addEventListener('click', async () => {
        await api('/logout', { method: 'POST' }).catch(() => {});
        session.clear();
        host.remove();
    });
    document.addEventListener('pointerdown', (event) => { if (!panel.hidden && !event.composedPath().includes(host)) toggle(false); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !panel.hidden) toggle(false); });
    // Déconnecté depuis un autre onglet : le bouton disparaît ici aussi.
    window.addEventListener('storage', () => { if (!session.token()) host.remove(); });

    // Regarder le site compte comme de l'activité : l'admin resté ouvert dans l'autre onglet ne se déconnecte pas.
    shareActivity();
    ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach((type) => document.addEventListener(type, shareActivity, { passive: true }));
}

// Connexion expirée ou serveur injoignable : le site reste celui des visiteurs.
start().catch(() => {});
